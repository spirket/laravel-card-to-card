use laravel::db::{self, col, values};
use laravel::event::Event;
use laravel_pardakht::{Code, Money, Order, Status};
use rand::distr::{Alphanumeric, SampleString};
use rand::seq::SliceRandom;
use serde::{Deserialize, Serialize};
use serde_json::{Value, json};

use crate::config::{seconds, settings};
use crate::gateway::{broken, fail};
use crate::{NAME, now, phones};

/// How much earlier than the payment a deposit's time may be, for clocks that differ.
const CLOCK: i64 = 60;

const DAY: i64 = 86400;

/// How long a payment that the customer says they paid waits for a person.
const CLAIM_LIFE: i64 = DAY;
/// For how long an amount isn't used again, while there are others.
const LATE_LIFE: i64 = 3 * DAY;

/// The event of a payment whose money arrived. The customer may have closed the page, so verify the payment and deliver
/// the order in its listener too.
#[derive(Clone, Debug, PartialEq, Eq, Event)]
pub struct PaymentConfirmed {
    /// The id that the application gave the payment.
    pub payment_id: String,
    /// The gateway's name.
    pub gateway: String,
    /// A person confirmed it, and not the SMS alone.
    pub by_hand: bool,
}

/// The event of a deposit that didn't confirm a payment by itself. A person can do it in the app.
#[derive(Clone, Debug, PartialEq, Eq, Event)]
pub struct DepositNeedsReview {
    /// The deposit's number in the table `card_to_card_deposits`.
    pub deposit_id: i64,
    /// The id of the card that the money came to.
    pub card: String,
    /// How much came.
    pub amount: Money,
    /// The payment that waits for this amount, if there is one.
    pub payment_id: Option<String>,
}

/// What became of a deposit.
mod became {
    /// It paid a payment.
    pub const MATCHED: &str = "matched";
    /// No payment waits for this amount.
    pub const UNMATCHED: &str = "unmatched";
    /// A payment waits for it, but a person must confirm it.
    pub const REVIEW: &str = "review";
    /// Another shop of the phone has the same card, so the app decides whose it is.
    pub const HELD: &str = "held";
    /// A person said that it isn't for a payment.
    pub const DISMISSED: &str = "dismissed";
}
use became::{DISMISSED, HELD, MATCHED, REVIEW, UNMATCHED};

const PENDING: &str = "pending";
const PAID: &str = "paid";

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

/// A row of `card_to_card_deposits`.
#[derive(Clone, Debug, db::FromRow)]
struct StoredDeposit {
    id: i64,
    sms_id: String,
    card: String,
    amount: i64,
    status: String,
    card_to_card_payment_id: Option<i64>,
    received_at: i64,
}

fn payments() -> db::Builder {
    db::table("card_to_card_payments")
}

fn deposits() -> db::Builder {
    db::table("card_to_card_deposits")
}

fn open_deposits() -> db::Builder {
    deposits().filter(col("status").is_in([UNMATCHED, REVIEW, HELD]))
}

/// The payment whose page has the token.
pub async fn by_token(token: &str) -> laravel::Result<Option<StoredPayment>> {
    payments().filter(col("token").eq(token)).first().await
}

/// Whether a card has a connected phone, so that a payment can start.
///
/// # Errors
///
/// Returns the errors of the database.
pub async fn ready() -> laravel::Result<bool> {
    Ok(!connected_cards().await?.is_empty())
}

/// What [`reserve`] gives a new payment.
pub struct Reserved {
    pub token: String,
    pub payable: i64,
    pub expires_at: i64,
}

/// Starts a payment with an amount that no other payment has had in the last minutes, whichever card the customer pays to.
/// It is always more than the order's, never less.
pub async fn reserve(order: &Order) -> laravel_pardakht::Result<Reserved> {
    let settings = settings().await.map_err(broken)?;
    let duplicate = || fail(Code::DuplicateOrder, "");
    let same = payments().filter(col("gateway").eq(NAME) & col("payment_id").eq(order.id.as_str()));
    if same.exists().await.map_err(broken)? {
        return Err(duplicate());
    }
    let cards = connected_cards().await.map_err(broken)?;
    let Some(first) = cards.first() else {
        return Err(fail(Code::GatewayUnreachable, "no phone is connected"));
    };
    let at = laravel::now();
    let started_at = now();
    let Some(payable) = unique_amount(order.amount.rials(), started_at).await.map_err(broken)? else {
        return Err(fail(
            Code::TooManyRequests,
            "every amount near this one is taken for some minutes",
        ));
    };
    let reserved = Reserved {
        token: Alphanumeric.sample_string(&mut rand::rng(), 48),
        payable,
        expires_at: started_at + seconds(settings.0.pay_for),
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
        reserved_until: started_at + seconds(settings.0.reserve_for),
        created_at: at.clone(),
        updated_at: at,
    };

    match payments().insert(row).await {
        Ok(_) => Ok(reserved),
        // The same order at the same time.
        Err(error) if db::is_unique_violation(&error) => Err(duplicate()),
        Err(error) => Err(broken(error)),
    }
}

/// Takes an amount of 1 to `max_extra` tomans more than the order's, or none when all of them are taken.
async fn unique_amount(amount: i64, at: i64) -> laravel::Result<Option<i64>> {
    let settings = settings().await?;
    let config = &settings.0;
    let amounts = db::table("card_to_card_amounts");
    let most = amount + config.max_extra * 10;
    let taken: Vec<i64> = amounts
        .clone()
        .filter(col("payable").between(amount, most) & col("reserved_until").ge(at))
        .pluck("payable")
        .await?;
    // The amounts of the last days come after the others, because a transfer to a Sheba can take hours, and it must not
    // pay for somebody else's order.
    let late: Vec<i64> = amounts
        .clone()
        .filter(col("payable").between(amount, most) & col("reserved_until").ge(at - LATE_LIFE))
        .pluck("payable")
        .await?;
    // People round to hundreds of tomans, so such an amount could be another person's transfer.
    let round = |payable: i64| payable % 1000 == 0 && config.max_extra >= 100;
    let mut free: Vec<i64> = (1..=config.max_extra)
        .map(|extra| amount + extra * 10)
        .filter(|payable| !taken.contains(payable) && !round(*payable))
        .collect();
    free.shuffle(&mut rand::rng());
    free.sort_by_key(|payable| late.contains(payable));
    for payable in free {
        let until = at + seconds(config.reserve_for);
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
    if open_deposits()
        .filter(col("card_to_card_payment_id").eq(row.id))
        .exists()
        .await?
    {
        return Ok(true);
    }
    // A phone that was offline may still bring the deposit.
    let phones = phones().await?;
    let heard = |card: &String| {
        phones
            .iter()
            .any(|phone| phone.last_seen_at.as_second() > row.reserved_until && phone.cards.contains(card))
    };

    Ok(!row.cards().iter().all(heard) && at <= row.reserved_until + CLAIM_LIFE)
}

/// Notes that the customer says they paid, which brings the payment to the top of the app's list.
pub async fn claim(token: &str) -> laravel::Result<()> {
    payments()
        .filter(col("token").eq(token) & col("status").eq(PENDING) & col("claimed_at").is_null())
        .update(values! { claimed_at: now(), updated_at: laravel::now() })
        .await?;

    Ok(())
}

/// What a phone read in an SMS.
#[derive(Clone, Debug, Deserialize)]
pub struct Deposit {
    pub sms_id: String,
    pub card: String,
    pub sender: String,
    pub amount: i64,
    #[serde(default)]
    pub balance_follows: Option<bool>,
    pub received_at: i64,
    /// Only finds the payment, and leaves it to [`settle`].
    #[serde(default)]
    pub hold: bool,
}

impl Deposit {
    /// Records the deposit, confirms the payment that has its amount, and returns what became of it. The same SMS changes
    /// nothing the second time.
    pub async fn add(&self, phone: i64) -> laravel::Result<String> {
        let (status, happened) = db::transaction_with_attempts(3, async |_| self.store(phone).await).await?;
        tell(happened).await;

        Ok(status)
    }

    async fn store(&self, phone: i64) -> laravel::Result<(String, Option<Happened>)> {
        let settings = settings().await?;
        let at = laravel::now();
        let added = deposits()
            .insert_or_ignore(values! {
                device_id: phone,
                sms_id: self.sms_id.as_str(),
                card: self.card.as_str(),
                sender: self.sender.as_str(),
                amount: self.amount,
                balance_follows: self.balance_follows,
                status: UNMATCHED,
                received_at: self.received_at,
                created_at: at.clone(),
                updated_at: at.clone(),
            })
            .await?;
        let row: StoredDeposit = deposits()
            .filter(col("sms_id").eq(self.sms_id.as_str()))
            .first_or_fail()
            .await?;
        if added == 0 {
            return Ok((row.status, None));
        }

        let mut found: Vec<StoredPayment> = payments()
            .filter(col("payable").eq(self.amount) & col("status").eq(PENDING))
            .filter(col("started_at").le(self.received_at + CLOCK) & col("reserved_until").ge(self.received_at))
            .get()
            .await?;
        found.retain(|payment| payment.cards().contains(&self.card));
        let mut needs_review = DepositNeedsReview {
            deposit_id: row.id,
            card: self.card.clone(),
            amount: Money::rial(self.amount),
            payment_id: None,
        };
        if found.is_empty() {
            return Ok((UNMATCHED.into(), Some(needs_review.into())));
        }

        let mut status = REVIEW;
        let mut payment_row = None;
        if let [payment] = &found[..] {
            needs_review.payment_id = Some(payment.payment_id.clone());
            payment_row = Some(payment.id);
            let config = &settings.0;
            let trusted = automatic().await?
                && (!config.check_balance || self.balance_follows != Some(false))
                && config.review_above.is_none_or(|most| self.amount < most.rials());
            if trusted && self.hold {
                status = HELD;
            } else if trusted && let Some(confirmed) = pay(payment, Some(&row), false).await? {
                return Ok((MATCHED.into(), Some(confirmed.into())));
            }
        }
        deposits()
            .filter(col("id").eq(row.id))
            .update(values! { status: status, card_to_card_payment_id: payment_row, updated_at: at })
            .await?;

        Ok((status.into(), (status == REVIEW).then(|| needs_review.into())))
    }
}

/// Pays the payment that a deposit with `hold` left open.
pub async fn settle(sms_id: &str) -> laravel::Result<bool> {
    let confirmed = db::transaction_with_attempts(3, async |_| {
        let row: Option<StoredDeposit> = open_deposits()
            .filter(col("sms_id").eq(sms_id) & col("status").eq(HELD))
            .lock_for_update()
            .first()
            .await?;
        let Some(row) = row.filter(|row| row.card_to_card_payment_id.is_some()) else {
            return Ok(None);
        };
        if !automatic().await? {
            return Ok(None);
        }
        let payment: Option<StoredPayment> = payments()
            .filter(col("id").eq(row.card_to_card_payment_id))
            .first()
            .await?;

        match payment {
            Some(payment) => pay(&payment, Some(&row), false).await,
            None => Ok(None),
        }
    })
    .await?;

    Ok(told(confirmed).await)
}

/// Confirms a payment by hand, with the deposit that paid it when there is one. It returns false when either was already
/// used.
pub async fn confirm(payment: i64, deposit: Option<i64>) -> laravel::Result<bool> {
    let confirmed = db::transaction_with_attempts(3, async |_| {
        let row: Option<StoredDeposit> = match deposit {
            Some(id) => {
                open_deposits()
                    .filter(col("id").eq(id))
                    .lock_for_update()
                    .first()
                    .await?
            }
            None => None,
        };
        if deposit.is_some() && row.is_none() {
            return Ok(None);
        }

        match payments().find::<StoredPayment>(payment).await? {
            Some(payment) => pay(&payment, row.as_ref(), true).await,
            None => Ok(None),
        }
    })
    .await?;

    Ok(told(confirmed).await)
}

/// Says that the money of a deposit with `hold` was for another shop.
pub async fn not_ours(sms_id: &str) -> laravel::Result<bool> {
    dismiss(open_deposits().filter(col("sms_id").eq(sms_id))).await
}

/// Says that a deposit isn't for a payment.
pub async fn not_a_payment(deposit: i64) -> laravel::Result<bool> {
    dismiss(open_deposits().filter(col("id").eq(deposit))).await
}

async fn dismiss(deposit: db::Builder) -> laravel::Result<bool> {
    let changed = deposit
        .update(values! { status: DISMISSED, updated_at: laravel::now() })
        .await?;

    Ok(changed == 1)
}

/// Pays a payment once, whoever asks at the same time. It returns none when the payment was already paid.
async fn pay(
    payment: &StoredPayment,
    by: Option<&StoredDeposit>,
    by_hand: bool,
) -> laravel::Result<Option<PaymentConfirmed>> {
    let at = laravel::now();
    let card = by.map_or(&payment.card, |deposit| &deposit.card);
    let changed = payments()
        .filter(col("id").eq(payment.id) & col("status").eq(PENDING))
        .update(values! { status: PAID, card: card.as_str(), paid_at: now(), updated_at: at.clone() })
        .await?;
    if changed != 1 {
        return Ok(None);
    }
    if let Some(deposit) = by {
        deposits()
            .filter(col("id").eq(deposit.id))
            .update(values! { status: MATCHED, card_to_card_payment_id: payment.id, updated_at: at })
            .await?;
    }

    Ok(Some(PaymentConfirmed {
        payment_id: payment.payment_id.clone(),
        gateway: payment.gateway.clone(),
        by_hand,
    }))
}

/// The event that a deposit or a person caused.
enum Happened {
    Confirmed(PaymentConfirmed),
    NeedsReview(DepositNeedsReview),
}

impl From<PaymentConfirmed> for Happened {
    fn from(event: PaymentConfirmed) -> Self {
        Self::Confirmed(event)
    }
}

impl From<DepositNeedsReview> for Happened {
    fn from(event: DepositNeedsReview) -> Self {
        Self::NeedsReview(event)
    }
}

/// Dispatches an event. A listener that fails must not make the phone send the deposit again.
async fn tell(happened: Option<Happened>) {
    let result = match happened {
        Some(Happened::Confirmed(event)) => event.dispatch().await,
        Some(Happened::NeedsReview(event)) => event.dispatch().await,
        None => Ok(()),
    };
    if let Err(error) = result {
        laravel::report(error);
    }
}

/// Tells about a confirmed payment, and whether there was one.
async fn told(confirmed: Option<PaymentConfirmed>) -> bool {
    let done = confirmed.is_some();
    tell(confirmed.map(Into::into)).await;

    done
}

/// Whether a deposit confirms its payment by itself. The shop turns it off and on in the app.
///
/// # Errors
///
/// Returns the errors of the database.
pub async fn automatic() -> laravel::Result<bool> {
    let off = db::table("card_to_card_options")
        .filter(col("name").eq("automatic") & col("value").eq("0"))
        .exists()
        .await?;

    Ok(!off)
}

/// Turns the automatic confirmation on or off.
///
/// # Errors
///
/// Returns the errors of the database.
pub async fn set_automatic(on: bool) -> laravel::Result<()> {
    db::table("card_to_card_options")
        .upsert(
            values! { name: "automatic", value: if on { "1" } else { "0" } },
            ["name"],
            ["value"],
        )
        .await?;

    Ok(())
}

/// What the app shows: the deposits and payments that wait for a person, and the last payments.
pub async fn inbox() -> laravel::Result<Value> {
    let open: Vec<StoredDeposit> = open_deposits()
        .filter(col("received_at").ge(now() - 3 * DAY))
        .order_by(col("received_at").desc())
        .limit(50)
        .get()
        .await?;
    let waiting: Vec<StoredPayment> = payments()
        .filter(col("status").eq(PENDING) & col("started_at").ge(now() - DAY))
        .order_by(db::raw!("case when claimed_at is null then 1 else 0 end"))
        .order_by(col("started_at").desc())
        .limit(50)
        .get()
        .await?;
    let paid: Vec<StoredPayment> = payments()
        .filter(col("status").eq(PAID))
        .order_by(col("paid_at").desc())
        .limit(20)
        .get()
        .await?;

    Ok(json!({
        "deposits": open.into_iter().map(InboxDeposit::from).collect::<Vec<_>>(),
        "waiting": waiting.into_iter().map(InboxPayment::from).collect::<Vec<_>>(),
        "paid": paid.into_iter().map(InboxPayment::from).collect::<Vec<_>>(),
    }))
}

#[derive(Serialize)]
struct InboxPayment {
    id: i64,
    order: String,
    card: String,
    cards: Vec<String>,
    amount: i64,
    payable: i64,
    started_at: i64,
    expires_at: i64,
    claimed: bool,
    paid_at: Option<i64>,
}

impl From<StoredPayment> for InboxPayment {
    fn from(row: StoredPayment) -> Self {
        Self {
            id: row.id,
            cards: row.cards(),
            order: row.payment_id,
            card: row.card,
            amount: row.amount,
            payable: row.payable,
            started_at: row.started_at,
            expires_at: row.expires_at,
            claimed: row.claimed_at.is_some(),
            paid_at: row.paid_at,
        }
    }
}

#[derive(Serialize)]
struct InboxDeposit {
    id: i64,
    card: String,
    amount: i64,
    received_at: i64,
    sms_id: String,
    review: bool,
    payment: Option<i64>,
}

impl From<StoredDeposit> for InboxDeposit {
    fn from(row: StoredDeposit) -> Self {
        Self {
            id: row.id,
            card: row.card,
            amount: row.amount,
            received_at: row.received_at,
            sms_id: row.sms_id,
            review: row.status != UNMATCHED,
            payment: row.card_to_card_payment_id,
        }
    }
}

/// The cards that have a phone which spoke lately, in the order of the settings.
async fn connected_cards() -> laravel::Result<Vec<String>> {
    let phones = phones().await?;
    let settings = settings().await?;

    Ok(settings
        .0
        .cards
        .iter()
        .filter(|card| {
            phones
                .iter()
                .any(|phone| phone.online && phone.cards.contains(&card.id))
        })
        .map(|card| card.id.clone())
        .collect())
}
