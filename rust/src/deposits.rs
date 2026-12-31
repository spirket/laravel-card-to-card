use std::cmp::Reverse;

use laravel::db::{self, Transaction, col, values};
use laravel::event::Event;
use laravel::prelude::Enum;
use laravel::time::Timestamp;
use laravel_pardakht::Money;
use serde::ser::SerializeStruct;
use serde::{Deserialize, Serialize, Serializer};
use serde_json::{Value, json};

use crate::config::{CardToCardConfig, ConfirmedBy, table, transaction};
use crate::iphone::trust;
use crate::now;
use crate::payments::{DAY, PAID, PENDING, StoredPayment, payments, waiting_rows};

/// How much earlier than the payment a deposit's time may be, for clocks that differ.
const CLOCK: i64 = 60;

/// The event of a deposit that has the amount of one payment, when
/// [`confirm`](crate::CardToCardConfig::confirm) is [`ConfirmedBy::Application`]. Nothing is paid until the application
/// calls [`confirm`] with the deposit's id, or [`reject`].
#[derive(Clone, Debug, PartialEq, Eq, Event)]
pub struct DepositMatched {
    /// What the bank's SMS told.
    pub deposit: Deposit,
    /// The id that the application gave the payment.
    pub payment_id: String,
    /// The gateway's name.
    pub gateway: String,
}

/// The event of a payment whose money arrived. The customer may have closed the page, so verify the payment and deliver
/// the order in its listener too.
#[derive(Clone, Debug, PartialEq, Eq, Event)]
pub struct PaymentConfirmed {
    /// The id that the application gave the payment.
    pub payment_id: String,
    /// The gateway's name.
    pub gateway: String,
    /// A person or the application confirmed it, and not the SMS alone.
    pub by_hand: bool,
    /// What the bank's SMS told, or none when it was confirmed without one.
    pub deposit: Option<Deposit>,
    /// Who confirmed it, as [`confirm`] was told, or `phone:` and the phone's id.
    pub by: Option<String>,
}

/// The event of a deposit that didn't confirm a payment by itself. A person can do it in the app, or in the application
/// with [`confirm`].
#[derive(Clone, Debug, PartialEq, Eq, Event)]
pub struct DepositNeedsReview {
    /// What the bank's SMS told.
    pub deposit: Deposit,
    /// The payment that waits for this amount, if there is one.
    pub payment_id: Option<String>,
}

/// What became of a deposit.
#[derive(Clone, Copy, Debug, PartialEq, Eq, Serialize, Deserialize, Enum)]
#[serde(rename_all = "lowercase")]
pub enum DepositStatus {
    /// It paid a payment.
    Matched,
    /// No payment waits for this amount.
    Unmatched,
    /// A payment waits for it, but somebody must confirm it.
    Review,
    /// Another shop of the phone has the same card, so the app decides whose it is.
    Held,
    /// A person said in the app that it isn't for a payment, or the money was for another shop.
    Dismissed,
    /// The application said with [`reject`] that it isn't for the payment.
    Rejected,
}
use DepositStatus::{Dismissed, Held, Matched, Rejected, Review, Unmatched};

/// All that the bank's SMS told of a deposit, and what became of it. What isn't known is none, and null in its JSON,
/// which has the times in Unix seconds.
#[derive(Clone, Debug, PartialEq, Eq)]
pub struct Deposit {
    /// Its number, for [`confirm`] and [`reject`].
    pub id: i64,
    /// What became of it.
    pub status: DepositStatus,
    /// The id of the shop's card that the money came to.
    pub card: String,
    /// Who sent the SMS.
    pub sender: String,
    /// The exact amount that came.
    pub amount: Money,
    /// The time of the SMS.
    pub received_at: Timestamp,
    /// The last four digits of the card that paid, if the SMS has them.
    pub payer_card: Option<String>,
    /// Who paid, if the SMS says it.
    pub payer_name: Option<String>,
    /// Whether the balance follows from the SMS before, or none when nobody can tell. A false one may be forged.
    pub balance_follows: Option<bool>,
    /// The payment that has this amount, or that it paid.
    pub payment_id: Option<String>,
    /// Who confirmed or rejected it.
    pub decided_by: Option<String>,
    /// When it was confirmed or rejected.
    pub decided_at: Option<Timestamp>,
    /// Why it was rejected.
    pub reason: Option<String>,
}

/// Writes the deposit as the JSON API has it.
impl Serialize for Deposit {
    fn serialize<S: Serializer>(&self, serializer: S) -> Result<S::Ok, S::Error> {
        let mut deposit = serializer.serialize_struct("Deposit", 13)?;
        deposit.serialize_field("id", &self.id)?;
        deposit.serialize_field("status", &self.status)?;
        deposit.serialize_field("card", &self.card)?;
        deposit.serialize_field("sender", &self.sender)?;
        deposit.serialize_field("amount", &self.amount)?;
        deposit.serialize_field("received_at", &self.received_at.as_second())?;
        deposit.serialize_field("payer_card", &self.payer_card)?;
        deposit.serialize_field("payer_name", &self.payer_name)?;
        deposit.serialize_field("balance_follows", &self.balance_follows)?;
        deposit.serialize_field("payment", &self.payment_id)?;
        deposit.serialize_field("decided_by", &self.decided_by)?;
        deposit.serialize_field("decided_at", &self.decided_at.map(Timestamp::as_second))?;
        deposit.serialize_field("reason", &self.reason)?;
        deposit.end()
    }
}

/// A row of the deposits.
#[derive(Clone, Debug, db::FromRow)]
struct StoredDeposit {
    id: i64,
    device_id: i64,
    sms_id: String,
    card: String,
    sender: String,
    amount: i64,
    balance_follows: Option<bool>,
    status: DepositStatus,
    card_to_card_payment_id: Option<i64>,
    received_at: i64,
    payer_card: Option<String>,
    payer_name: Option<String>,
    decided_by: Option<String>,
    decided_at: Option<i64>,
    reason: Option<String>,
}

impl StoredDeposit {
    /// The row as the application gets it.
    fn deposit(self, payment_id: Option<String>) -> laravel::Result<Deposit> {
        Ok(Deposit {
            id: self.id,
            status: self.status,
            card: self.card,
            sender: self.sender,
            amount: Money::rial(self.amount),
            received_at: Timestamp::from_second(self.received_at)?,
            payer_card: self.payer_card,
            payer_name: self.payer_name,
            balance_follows: self.balance_follows,
            payment_id,
            decided_by: self.decided_by,
            decided_at: self.decided_at.map(Timestamp::from_second).transpose()?,
            reason: self.reason,
        })
    }

    /// Stores the status of an open deposit, and the payment that has its amount.
    async fn mark(&self) -> laravel::Result<()> {
        all_deposits()
            .filter(col("id").eq(self.id))
            .update(values! {
                status: self.status,
                card_to_card_payment_id: self.card_to_card_payment_id,
                updated_at: laravel::now(),
            })
            .await?;

        Ok(())
    }
}

fn all_deposits() -> db::Builder {
    table(|tables| tables.deposits)
}

/// The statuses that wait for a decision. A held deposit can go to review, so in this order none is read twice.
const OPEN: [DepositStatus; 3] = [Review, Held, Unmatched];

pub fn open_deposits() -> db::Builder {
    all_deposits().filter(col("status").is_in(OPEN))
}

/// The newest 100 deposits with this status, or without one those that wait for a decision.
///
/// # Errors
///
/// Returns the errors of the database.
pub async fn deposits(status: Option<DepositStatus>) -> laravel::Result<Vec<Deposit>> {
    // The index has the newest of one status, so each is asked for by itself, and not all that are open are read.
    let mut rows: Vec<StoredDeposit> = Vec::new();
    for one in status.map_or(OPEN.to_vec(), |status| vec![status]) {
        let newest: Vec<StoredDeposit> = all_deposits()
            .filter(col("status").eq(one))
            .order_by(col("received_at").desc())
            .order_by(col("id").desc())
            .limit(100)
            .get()
            .await?;
        rows.extend(newest);
    }
    rows.sort_by_key(|row| Reverse((row.received_at, row.id)));
    rows.truncate(100);
    let ids: Vec<i64> = rows.iter().filter_map(|row| row.card_to_card_payment_id).collect();
    let found: Vec<StoredPayment> = if ids.is_empty() {
        Vec::new()
    } else {
        payments().filter(col("id").is_in(ids)).get().await?
    };

    rows.into_iter()
        .map(|row| {
            let payment = found
                .iter()
                .find(|payment| row.card_to_card_payment_id == Some(payment.id));
            let payment_id = payment.map(|payment| payment.payment_id.clone());

            row.deposit(payment_id)
        })
        .collect()
}

/// What a phone read in an SMS.
#[derive(Clone, Debug, Deserialize)]
pub struct Report {
    pub sms_id: String,
    pub card: String,
    pub sender: String,
    pub amount: i64,
    #[serde(default)]
    pub balance_follows: Option<bool>,
    pub received_at: i64,
    /// An older app doesn't send this and the next one.
    #[serde(default)]
    pub payer_card: Option<String>,
    #[serde(default)]
    pub payer_name: Option<String>,
    /// Only finds the payment, and leaves it to [`settle`].
    #[serde(default)]
    pub hold: bool,
}

impl Report {
    /// Records the deposit, and confirms the payment that has its amount, or tells the application about it when that
    /// decides. It returns what became of it. The same SMS changes nothing the second time.
    pub async fn add(&self, config: &CardToCardConfig, phone: i64) -> laravel::Result<DepositStatus> {
        let (status, happened) = transaction(async |_: &mut Transaction<'_>| self.store(config, phone).await).await?;
        tell(happened).await;

        Ok(status)
    }

    /// [`add`](Self::add) inside a transaction. It returns also the event to tell after the commit.
    pub async fn store(
        &self,
        config: &CardToCardConfig,
        phone: i64,
    ) -> laravel::Result<(DepositStatus, Option<Happened>)> {
        let at = laravel::now();
        let added = all_deposits()
            .insert_or_ignore(values! {
                device_id: phone,
                sms_id: self.sms_id.as_str(),
                card: self.card.as_str(),
                sender: self.sender.as_str(),
                amount: self.amount,
                balance_follows: self.balance_follows,
                status: Unmatched,
                received_at: self.received_at,
                payer_card: self.payer_card.as_deref(),
                payer_name: self.payer_name.as_deref(),
                created_at: at.clone(),
                updated_at: at,
            })
            .await?;
        let mut row: StoredDeposit = all_deposits()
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
        let [payment] = &found[..] else {
            if !found.is_empty() {
                row.status = Review;
                row.mark().await?;
            }
            let needs_review = DepositNeedsReview {
                deposit: row.clone().deposit(None)?,
                payment_id: None,
            };

            return Ok((row.status, Some(needs_review.into())));
        };

        let reports = config.confirm == ConfirmedBy::Application;
        let trusted = reports
            || ((!config.check_balance || self.balance_follows != Some(false))
                && !config.waits(self.amount)
                && automatic().await?);
        if trusted
            && !reports
            && !self.hold
            && let Some(confirmed) = pay(payment, Some(row.clone()), false, None).await?
        {
            return Ok((Matched, Some(confirmed.into())));
        }
        row.status = if trusted && self.hold { Held } else { Review };
        row.card_to_card_payment_id = Some(payment.id);
        row.mark().await?;
        let status = row.status;
        if status == Held {
            return Ok((status, None));
        }
        if reports {
            return Ok((status, Some(matched(payment, row)?.into())));
        }
        let needs_review = DepositNeedsReview {
            deposit: row.deposit(Some(payment.payment_id.clone()))?,
            payment_id: Some(payment.payment_id.clone()),
        };

        Ok((status, Some(needs_review.into())))
    }
}

/// Notes that the balance of a deposit follows after all, because the message between them came late, and confirms the
/// payment that waited for it.
pub async fn prove(config: &CardToCardConfig, sms_id: &str) -> laravel::Result<Option<Happened>> {
    let deposit = || open_deposits().filter(col("sms_id").eq(sms_id));
    deposit().update(values! { balance_follows: true }).await?;
    let Some(row) = locked(deposit()).await? else {
        return Ok(None);
    };
    if config.confirm == ConfirmedBy::Application || config.waits(row.amount) || !automatic().await? {
        return Ok(None);
    }

    match payment_of(&row).await? {
        Some(payment) => Ok(pay(&payment, Some(row), false, None).await?.map(Into::into)),
        None => Ok(None),
    }
}

fn matched(payment: &StoredPayment, row: StoredDeposit) -> laravel::Result<DepositMatched> {
    Ok(DepositMatched {
        deposit: row.deposit(Some(payment.payment_id.clone()))?,
        payment_id: payment.payment_id.clone(),
        gateway: payment.gateway.clone(),
    })
}

/// Ends what a report with `hold` left open: it pays the payment or tells the application about it, or says that the money
/// was for another shop.
pub async fn settle(config: &CardToCardConfig, sms_id: &str, ours: bool) -> laravel::Result<bool> {
    let deposit = open_deposits().filter(col("sms_id").eq(sms_id));
    if !ours {
        return close(deposit, Dismissed, Decision::default()).await;
    }
    let held = deposit.filter(col("status").eq(Held));

    happens(async |_: &mut Transaction<'_>| {
        let Some(mut row) = locked(held.clone()).await? else {
            return Ok(None);
        };
        let Some(payment) = payment_of(&row).await? else {
            return Ok(None);
        };
        if config.confirm == ConfirmedBy::Application {
            row.status = Review;
            row.mark().await?;

            return Ok(Some(matched(&payment, row)?.into()));
        }
        if !automatic().await? {
            return Ok(None);
        }

        Ok(pay(&payment, Some(row), false, None).await?.map(Into::into))
    })
    .await
}

/// What the application says of a deposit.
#[derive(Clone, Debug, Default, PartialEq, Eq)]
pub struct Decision {
    /// The payment that the deposit paid, for a deposit without one or of another one. Only [`confirm`] uses it.
    pub payment_id: Option<String>,
    /// Who decided, to keep with the deposit.
    pub by: Option<String>,
    /// Why it was rejected. Only [`reject`] uses it.
    pub reason: Option<String>,
}

/// Confirms the payment of a deposit, which [`PaymentConfirmed`] tells then. It returns false when the deposit or the
/// payment was already decided, or there is no such one.
///
/// # Errors
///
/// Returns the errors of the database.
pub async fn confirm(deposit: i64, decision: Decision) -> laravel::Result<bool> {
    happens(async |_: &mut Transaction<'_>| {
        let Some(row) = locked(open_deposits().filter(col("id").eq(deposit))).await? else {
            return Ok(None);
        };
        let payment = match &decision.payment_id {
            Some(id) => pending(id).await?,
            None => payment_of(&row).await?,
        };

        match payment {
            Some(payment) => Ok(pay(&payment, Some(row), true, decision.by.clone())
                .await?
                .map(Into::into)),
            None => Ok(None),
        }
    })
    .await
}

/// Confirms a payment whose deposit no SMS told of, such as a transfer to the Sheba. It returns false as [`confirm`] does.
///
/// # Errors
///
/// Returns the errors of the database.
pub async fn confirm_payment(payment_id: &str, by: Option<&str>) -> laravel::Result<bool> {
    happens(async |_: &mut Transaction<'_>| match pending(payment_id).await? {
        Some(payment) => Ok(pay(&payment, None, true, by.map(str::to_owned)).await?.map(Into::into)),
        None => Ok(None),
    })
    .await
}

/// Says that a deposit isn't for the payment. The payment stays open until its time is over, because its own deposit may
/// still come. It returns false when the deposit was already decided, or there is no such one.
///
/// # Errors
///
/// Returns the errors of the database.
pub async fn reject(deposit: i64, decision: Decision) -> laravel::Result<bool> {
    close(open_deposits().filter(col("id").eq(deposit)), Rejected, decision).await
}

/// Confirms a payment as a person did in the app, with the deposit that paid it when there is one. It returns false when
/// either was already used.
pub async fn confirm_in_app(phone: i64, payment: i64, deposit: Option<i64>) -> laravel::Result<bool> {
    happens(async |_: &mut Transaction<'_>| {
        let row = match deposit {
            Some(id) => locked(open_deposits().filter(col("id").eq(id))).await?,
            None => None,
        };
        if deposit.is_some() && row.is_none() {
            return Ok(None);
        }

        match payments().find::<StoredPayment>(payment).await? {
            Some(payment) => Ok(pay(&payment, row, true, by_phone(phone)).await?.map(Into::into)),
            None => Ok(None),
        }
    })
    .await
}

/// Says that a deposit isn't for a payment, as a person did in the app.
pub async fn dismiss_in_app(phone: i64, deposit: i64) -> laravel::Result<bool> {
    let decision = Decision {
        by: by_phone(phone),
        ..Decision::default()
    };

    close(open_deposits().filter(col("id").eq(deposit)), Dismissed, decision).await
}

/// What is kept of a decision in the app.
fn by_phone(phone: i64) -> Option<String> {
    Some(format!("phone:{phone}"))
}

async fn locked(deposit: db::Builder) -> laravel::Result<Option<StoredDeposit>> {
    deposit.lock_for_update().first().await
}

async fn payment_of(row: &StoredDeposit) -> laravel::Result<Option<StoredPayment>> {
    match row.card_to_card_payment_id {
        Some(id) => payments().find(id).await,
        None => Ok(None),
    }
}

/// The open payment with the application's id.
async fn pending(payment_id: &str) -> laravel::Result<Option<StoredPayment>> {
    payments()
        .filter(col("payment_id").eq(payment_id) & col("status").eq(PENDING))
        .first()
        .await
}

/// Ends an open deposit without a payment.
async fn close(deposit: db::Builder, status: DepositStatus, decision: Decision) -> laravel::Result<bool> {
    let changed = deposit
        .update(values! {
            status: status,
            decided_by: decision.by,
            decided_at: now(),
            reason: decision.reason,
            updated_at: laravel::now(),
        })
        .await?;

    Ok(changed == 1)
}

/// Pays a payment once, whoever asks at the same time. It returns none when the payment was already paid.
async fn pay(
    payment: &StoredPayment,
    deposit: Option<StoredDeposit>,
    by_hand: bool,
    by: Option<String>,
) -> laravel::Result<Option<PaymentConfirmed>> {
    let card = deposit.as_ref().map_or(&payment.card, |deposit| &deposit.card);
    let changed = payments()
        .filter(col("id").eq(payment.id) & col("status").eq(PENDING))
        .update(values! {
            status: PAID,
            card: card.as_str(),
            paid_at: now(),
            decided_by: by.as_deref(),
            updated_at: laravel::now(),
        })
        .await?;
    if changed != 1 {
        return Ok(None);
    }
    let mut paid_by = None;
    if let Some(mut row) = deposit {
        row.status = Matched;
        row.decided_by.clone_from(&by);
        row.decided_at = by_hand.then(now);
        all_deposits()
            .filter(col("id").eq(row.id))
            .update(values! {
                status: row.status,
                card_to_card_payment_id: payment.id,
                decided_by: by.as_deref(),
                decided_at: row.decided_at,
                updated_at: laravel::now(),
            })
            .await?;
        if by_hand {
            trust(row.device_id, &row.sms_id).await?;
        }
        paid_by = Some(row.deposit(Some(payment.payment_id.clone()))?);
    }

    Ok(Some(PaymentConfirmed {
        payment_id: payment.payment_id.clone(),
        gateway: payment.gateway.clone(),
        by_hand,
        deposit: paid_by,
        by,
    }))
}

/// The event that a deposit or a decision caused.
pub enum Happened {
    Matched(DepositMatched),
    Confirmed(PaymentConfirmed),
    NeedsReview(DepositNeedsReview),
}

impl From<DepositMatched> for Happened {
    fn from(event: DepositMatched) -> Self {
        Self::Matched(event)
    }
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

/// Runs the change in one transaction, and tells the application its event. It returns false when there is none.
async fn happens<F>(change: F) -> laravel::Result<bool>
where
    F: AsyncFnOnce(&mut Transaction<'_>) -> laravel::Result<Option<Happened>> + Clone,
{
    let happened = transaction(change).await?;
    let done = happened.is_some();
    tell(happened).await;

    Ok(done)
}

/// Dispatches an event. A listener that fails must not make the phone send the deposit again.
pub async fn tell(happened: Option<Happened>) {
    let result = match happened {
        Some(Happened::Matched(event)) => event.dispatch().await,
        Some(Happened::Confirmed(event)) => event.dispatch().await,
        Some(Happened::NeedsReview(event)) => event.dispatch().await,
        None => Ok(()),
    };
    if let Err(error) = result {
        laravel::report(error);
    }
}

fn options() -> db::Builder {
    table(|tables| tables.options)
}

/// Whether a deposit confirms its payment by itself. The shop turns it off and on in the app.
///
/// # Errors
///
/// Returns the errors of the database.
pub async fn automatic() -> laravel::Result<bool> {
    let off = options()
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
    let value = if on { "1" } else { "0" };
    // Not an upsert, because Laravel's needs MySQL 8 and fails on MariaDB.
    if options()
        .insert_or_ignore(values! { name: "automatic", value: value })
        .await?
        == 0
    {
        options()
            .filter(col("name").eq("automatic"))
            .update(values! { value: value })
            .await?;
    }

    Ok(())
}

/// What the app shows: the deposits and payments that wait for a person, and the last payments. It has no deposits when the
/// application decides about them, because then nobody can do it in the app.
pub async fn inbox(config: &CardToCardConfig) -> laravel::Result<Value> {
    let open: Vec<StoredDeposit> = if config.confirm == ConfirmedBy::Application {
        Vec::new()
    } else {
        open_deposits()
            .filter(col("received_at").ge(now() - 3 * DAY))
            .order_by(col("received_at").desc())
            .limit(50)
            .get()
            .await?
    };
    let waiting = waiting_rows(DAY, 50).await?;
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
            review: row.status != Unmatched,
            payment: row.card_to_card_payment_id,
        }
    }
}
