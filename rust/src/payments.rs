use std::collections::{HashMap, HashSet};

use laravel::db::{self, Transaction, col, values};
use laravel_pardakht::{Code, Money, Order, Status};
use rand::distr::{Alphanumeric, SampleString};
use rand::seq::SliceRandom;
use serde::Serialize;
use serde_json::json;

use crate::config::{CardToCardConfig, seconds, settings, table, transaction};
use crate::deposits::open_deposits;
use crate::gateway::{broken, fail};
use crate::phones::phones_of;
use crate::{Card, NAME, cards, now};

/// How long a payment that the customer says they paid waits for a person.
const CLAIM_LIFE: i64 = DAY;
/// For how long an amount isn't used again, while there are others.
const LATE_LIFE: i64 = 3 * DAY;

pub const DAY: i64 = 86400;

pub const PENDING: &str = "pending";
pub const PAID: &str = "paid";

/// A row of `card_to_card_payments`.
#[derive(Clone, Debug, db::FromRow)]
pub struct StoredPayment {
    pub id: i64,
    pub token: String,
    pub payment_id: String,
    pub gateway: String,
    pub card: String,
    pub cards: String,
    pub amount: i64,
    pub payable: i64,
    pub callback_url: String,
    pub status: String,
    pub started_at: i64,
    pub expires_at: i64,
    pub reserved_until: i64,
    pub claimed_at: Option<i64>,
    pub paid_at: Option<i64>,
}

impl StoredPayment {
    /// The cards that the customer may pay to.
    pub fn cards(&self) -> Vec<String> {
        serde_json::from_str(&self.cards).unwrap_or_default() // `reserve` wrote it
    }

    pub fn paid(&self) -> bool {
        self.status == PAID
    }
}

pub fn payments() -> db::Builder {
    table(|tables| tables.payments)
}

/// The payment whose page has the token.
async fn by_token(token: &str) -> laravel::Result<Option<StoredPayment>> {
    payments().filter(col("token").eq(token)).first().await
}

/// Whether a card has a connected phone, so that a payment can start.
///
/// # Errors
///
/// Returns the errors of the database.
pub async fn ready() -> laravel::Result<bool> {
    Ok(!connected_cards(&settings().await?).await?.is_empty())
}

/// What [`reserve`] gives a new payment.
pub struct Reserved {
    pub token: String,
    pub payable: i64,
    pub expires_at: i64,
}

/// Starts a payment with an amount that no other payment has had in the last minutes, whichever card the customer pays to.
/// It is always more than the order's, never less.
pub async fn reserve(config: &CardToCardConfig, order: &Order) -> laravel_pardakht::Result<Reserved> {
    let duplicate = || fail(Code::DuplicateOrder, "");
    let same = payments().filter(col("gateway").eq(NAME) & col("payment_id").eq(order.id.as_str()));
    if same.exists().await.map_err(broken)? {
        return Err(duplicate());
    }
    let cards = connected_cards(config).await.map_err(broken)?;
    let Some(first) = cards.first() else {
        return Err(fail(Code::GatewayUnreachable, "no phone is connected"));
    };
    let at = laravel::now();
    let started_at = now();
    let Some((payable, before)) = unique_amount(config, order.amount.rials(), started_at)
        .await
        .map_err(broken)?
    else {
        return Err(fail(
            Code::TooManyRequests,
            "every amount near this one is taken for some minutes",
        ));
    };
    let reserved = Reserved {
        token: Alphanumeric.sample_string(&mut rand::rng(), 48),
        payable,
        expires_at: started_at + seconds(config.pay_for),
    };
    let row = values! {
        token: reserved.token.as_str(),
        payment_id: order.id.as_str(),
        gateway: NAME,
        card: first.as_str(),
        cards: json!(cards).to_string(),
        amount: order.amount.rials(),
        payable: payable,
        callback_url: order.callback_url.as_str(),
        status: PENDING,
        started_at: started_at,
        expires_at: reserved.expires_at,
        reserved_until: started_at + seconds(config.reserve_for),
        created_at: at.clone(),
        updated_at: at,
    };

    // In a transaction of its own, because the application may have one, which must survive a duplicate.
    let row = &row;
    let Err(error) = transaction(async |_: &mut Transaction<'_>| payments().insert(row.clone()).await).await else {
        return Ok(reserved);
    };
    // Nobody saw the amount, so it goes back to what it was. If this fails too, it is only free some minutes later.
    let _ = table(|tables| tables.amounts)
        .filter(col("payable").eq(payable))
        .update(values! { reserved_until: before })
        .await;

    Err(if db::is_unique_violation(&error) {
        duplicate() // the same order at the same time
    } else {
        broken(error)
    })
}

#[derive(db::FromRow)]
struct Amount {
    payable: i64,
    reserved_until: i64,
}

/// Takes an amount of 1 to `max_extra` tomans more than the order's, or none when all of them are taken. It returns also
/// until when the amount was reserved before, to give it back.
async fn unique_amount(config: &CardToCardConfig, amount: i64, at: i64) -> laravel::Result<Option<(i64, i64)>> {
    let most = amount + config.max_extra * 10;
    let late: Vec<Amount> = table(|tables| tables.amounts)
        .filter(col("payable").between(amount, most) & col("reserved_until").ge(at - LATE_LIFE))
        .get()
        .await?;
    let late: HashMap<i64, i64> = late.into_iter().map(|row| (row.payable, row.reserved_until)).collect();
    // People round to hundreds of tomans, so such an amount could be another person's transfer.
    let round = |payable: i64| payable % 1000 == 0 && config.max_extra >= 100;
    let (mut again, mut free): (Vec<i64>, Vec<i64>) = (1..=config.max_extra)
        .map(|extra| amount + extra * 10)
        .filter(|payable| !round(*payable))
        .partition(|payable| late.contains_key(payable));
    free.shuffle(&mut rand::rng());
    let until = at + seconds(config.reserve_for);
    if let Some(payable) = take(&free, at, until).await? {
        return Ok(Some((payable, 0)));
    }

    // The amounts of the last days come after the others, because a transfer to a Sheba can take hours, and it must not
    // pay for somebody else's order. The one that was used the longest ago comes first, and last are those whose customers
    // say that they paid.
    let claimed: Vec<i64> = payments()
        .filter(col("payable").between(amount, most) & col("status").eq(PENDING))
        .filter(col("started_at").ge(at - LATE_LIFE) & col("claimed_at").ge(at - CLAIM_LIFE))
        .pluck("payable")
        .await?;
    let claimed: HashSet<i64> = claimed.into_iter().collect();
    again.retain(|payable| late[payable] < at);
    again.sort_by_key(|payable| (claimed.contains(payable), late[payable]));
    // Payments that start together don't all ask for the same amount.
    let quiet = again.partition_point(|payable| !claimed.contains(payable));
    again[..quiet / 10].shuffle(&mut rand::rng());

    Ok(take(&again, at, until).await?.map(|payable| (payable, late[&payable])))
}

/// Reserves the first of the amounts that nobody else took.
async fn take(payables: &[i64], at: i64, until: i64) -> laravel::Result<Option<i64>> {
    let amounts = table(|tables| tables.amounts);
    for &payable in payables {
        let mut took = amounts
            .clone()
            .insert_or_ignore(values! { payable: payable, reserved_until: until })
            .await?;
        if took == 0 {
            took = amounts
                .clone()
                .filter(col("payable").eq(payable) & col("reserved_until").lt(at))
                .update(values! { reserved_until: until })
                .await?;
        }
        if took == 1 {
            return Ok(Some(payable));
        }
    }

    Ok(None)
}

/// Makes the payment paid, or tells why it isn't.
pub async fn check(asked: &mut laravel_pardakht::Payment) -> laravel_pardakht::Result<()> {
    let row = by_token(&asked.token).await.map_err(broken)?;
    let Some(row) = row.filter(|row| row.payment_id == asked.id) else {
        return Err(fail(Code::PaymentNotFound, ""));
    };
    if row.amount != asked.amount.rials() {
        return Err(fail(
            Code::AmountMismatch,
            format!("the payment is of {}", Money::rial(row.amount)),
        ));
    }
    if row.paid() {
        asked.status = Status::Paid;
        asked.tracking_code = (100_000 + row.id).to_string();

        return Ok(());
    }

    Err(fail(
        if undecided(&row).await.map_err(broken)? {
            Code::InProgress
        } else {
            Code::NotPaid
        },
        "",
    ))
}

/// Whether the money of a pending payment may still come, or came and waits for a person.
async fn undecided(row: &StoredPayment) -> laravel::Result<bool> {
    let at = now();
    if at <= row.reserved_until || row.claimed_at.is_some_and(|claimed| at <= claimed + CLAIM_LIFE) {
        return Ok(true);
    }
    if waits_for_a_decision(row).await? {
        return Ok(true);
    }
    // A phone that was offline may still bring the deposit. An iPhone doesn't send again.
    let phones = phones_of(&settings().await?).await?;
    let heard = |card: &String| {
        phones.iter().any(|phone| {
            (phone.iphone || phone.last_seen_at.as_second() > row.reserved_until) && phone.cards.contains(card)
        })
    };

    Ok(!row.cards().iter().all(heard) && at <= row.reserved_until + CLAIM_LIFE)
}

/// Where a payment stands for its customer.
#[derive(Clone, Copy, Debug, PartialEq, Eq, Serialize)]
#[serde(rename_all = "lowercase")]
pub enum PaymentStatus {
    /// The customer has time to pay.
    Pending,
    /// A deposit with its amount came, and waits for a decision.
    Review,
    /// The money came.
    Paid,
    /// The customer's time is over. A deposit that comes late can still pay it.
    Expired,
}

/// A payment as its customer sees it. The JSON of [`payment_routes`](crate::payment_routes) is this. Its times are in Unix
/// seconds.
#[derive(Clone, Debug, PartialEq, Eq, Serialize)]
pub struct CardPayment {
    /// What the payment is known by in its address.
    pub token: String,
    /// Where it stands.
    pub status: PaymentStatus,
    /// The order's own amount.
    pub amount: Money,
    /// The exact amount to pay, which is a little more.
    pub payable: Money,
    /// The cards that the customer may pay to.
    pub cards: Vec<Card>,
    /// When it started.
    pub started_at: i64,
    /// When the customer's time is over.
    pub expires_at: i64,
    /// How long the customer still has.
    pub seconds_left: i64,
    /// The customer says that they paid.
    pub claimed: bool,
    /// The order's callback URL, with what `verify` knows the payment by.
    pub back_url: String,
    /// The shop's name.
    pub shop: String,
    /// The address of the shop's logo.
    pub logo: String,
}

/// The payment with this token, or none.
///
/// # Errors
///
/// Returns the errors of the database and of the settings.
pub async fn payment(token: &str) -> laravel::Result<Option<CardPayment>> {
    let Some(row) = by_token(token).await? else {
        return Ok(None);
    };
    let config = settings().await?;
    let at = now();
    let status = if row.paid() {
        PaymentStatus::Paid
    } else if waits_for_a_decision(&row).await? {
        PaymentStatus::Review
    } else if at >= row.expires_at {
        PaymentStatus::Expired
    } else {
        PaymentStatus::Pending
    };
    let shown = row.cards();
    let mut cards = cards().await?;
    // A card that was removed after the payment started isn't shown.
    cards.retain(|card| shown.contains(&card.id));

    Ok(Some(CardPayment {
        status,
        amount: Money::rial(row.amount),
        payable: Money::rial(row.payable),
        cards,
        started_at: row.started_at,
        expires_at: row.expires_at,
        seconds_left: (row.expires_at - at).max(0),
        claimed: row.claimed_at.is_some(),
        back_url: back(&row),
        shop: config.shop,
        logo: config.logo,
        token: row.token,
    }))
}

/// The shop's own address, with the token by which `verify` knows the payment.
fn back(payment: &StoredPayment) -> String {
    let (address, fragment) = match payment.callback_url.split_once('#') {
        Some((address, fragment)) => (address, format!("#{fragment}")),
        None => (payment.callback_url.as_str(), String::new()),
    };
    let mark = if address.contains('?') { '&' } else { '?' };

    format!("{address}{mark}{NAME}={}{fragment}", payment.token)
}

/// Notes that the customer says they paid, which brings the payment to the top of the lists.
///
/// # Errors
///
/// Returns the errors of the database.
pub async fn claim(token: &str) -> laravel::Result<()> {
    payments()
        .filter(col("token").eq(token) & col("status").eq(PENDING) & col("claimed_at").is_null())
        .update(values! { claimed_at: now(), updated_at: laravel::now() })
        .await?;

    Ok(())
}

/// A payment that waits for its deposit. Its times are in Unix seconds.
#[derive(Clone, Debug, PartialEq, Eq, Serialize)]
pub struct WaitingPayment {
    /// The id that the application gave the payment.
    #[serde(rename = "payment")]
    pub payment_id: String,
    /// The gateway's name.
    pub gateway: String,
    /// The order's own amount.
    pub amount: Money,
    /// The exact amount to pay.
    pub payable: Money,
    /// The ids of the cards that the customer may pay to.
    pub cards: Vec<String>,
    /// When it started.
    pub started_at: i64,
    /// When the customer's time is over.
    pub expires_at: i64,
    /// The customer says that they paid.
    pub claimed: bool,
}

/// The payments of the last three days that wait for their deposit, the newest 100, with those first whose customer says
/// that they paid.
///
/// # Errors
///
/// Returns the errors of the database.
pub async fn waiting() -> laravel::Result<Vec<WaitingPayment>> {
    let rows = waiting_rows(3 * DAY, 100).await?.into_iter();

    Ok(rows
        .map(|row| WaitingPayment {
            cards: row.cards(),
            payment_id: row.payment_id,
            gateway: row.gateway,
            amount: Money::rial(row.amount),
            payable: Money::rial(row.payable),
            started_at: row.started_at,
            expires_at: row.expires_at,
            claimed: row.claimed_at.is_some(),
        })
        .collect())
}

pub async fn waiting_rows(life: i64, most: u64) -> laravel::Result<Vec<StoredPayment>> {
    payments()
        .filter(col("status").eq(PENDING) & col("started_at").ge(now() - life))
        .order_by(db::raw!("case when claimed_at is null then 1 else 0 end"))
        .order_by(col("started_at").desc())
        .limit(most)
        .get()
        .await
}

/// Whether a deposit with the payment's amount came, and nobody has decided about it.
async fn waits_for_a_decision(row: &StoredPayment) -> laravel::Result<bool> {
    open_deposits()
        .filter(col("card_to_card_payment_id").eq(row.id))
        .exists()
        .await
}

/// The cards that have a phone which spoke lately, in the order of [`cards`].
async fn connected_cards(config: &CardToCardConfig) -> laravel::Result<Vec<String>> {
    let phones = phones_of(config).await?;

    Ok(cards()
        .await?
        .into_iter()
        .filter(|card| {
            phones
                .iter()
                .any(|phone| phone.online && phone.cards.contains(&card.id))
        })
        .map(|card| card.id)
        .collect())
}
