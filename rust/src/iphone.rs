//! An iPhone has no app, because apps there can't read SMS. A Shortcut on it sends the bank's messages, and they are read
//! here.

use std::collections::BTreeMap;

use laravel::db::{Transaction, col, values};
use laravel::prelude::route;
use laravel::time::{Dates, Timestamp, ToSpan};
use rand::distr::{Alphanumeric, SampleString};
use serde::ser::SerializeStruct;
use serde::{Deserialize, Serialize, Serializer};

use crate::config::{CardToCardConfig, transaction};
use crate::deposits::{Report, prove, tell};
use crate::phones::{Device, all_devices, devices, hash, no_address};
use crate::sms::{self, BankSms};
use crate::{Card, DepositStatus, cards, now, phone_api};

const KEY_LIFE_IN_HOURS: i64 = 24;

/// For how many seconds the same text counts once, for an iPhone with two automations that both send it.
const REPEATED_WITHIN: i64 = 600;

/// How many seconds a message may come after the next one, and still show that the next one is true.
const LATE_WITHIN: i64 = 600;

/// How many balances that don't follow are kept, and how many deposits of each.
const MOST_APART: usize = 20;

/// What a message that an iPhone sent was.
#[derive(Clone, Copy, Debug, PartialEq, Eq, Serialize, Deserialize)]
#[serde(rename_all = "snake_case")]
pub enum SmsKind {
    /// A request without a text, which only tells that the Shortcut reaches this site.
    Test,
    /// Money came in.
    Deposit,
    /// Money went out.
    Withdrawal,
    /// It tells of another account of the same bank.
    AnotherAccount,
    /// It looks like a deposit, but its amount can't be read. It needs one of the
    /// [`sms_patterns`](crate::CardToCardConfig::sms_patterns).
    Unreadable,
    /// It came twice.
    Repeated,
    /// It isn't about money that moved.
    Other,
}

/// What connects one iPhone, which has no app but a Shortcut that sends the bank's SMS of one card. Whoever has the key can
/// report deposits to that card, so show it only to the shop's manager.
#[derive(Clone, Debug, PartialEq, Eq)]
pub struct IPhoneKey {
    /// The phone's number, for [`connected`](crate::connected).
    pub phone: i64,
    /// Where the Shortcut sends the SMS.
    pub address: String,
    /// It is in each request of the Shortcut. Only its hash is stored, so it can't be shown again.
    pub key: String,
    /// Until when the first request must come. After that the key works until [`revoke`](crate::revoke).
    pub expires_at: Timestamp,
}

/// Writes the key as the JSON API has it.
impl Serialize for IPhoneKey {
    fn serialize<S: Serializer>(&self, serializer: S) -> Result<S::Ok, S::Error> {
        let mut key = serializer.serialize_struct("IPhoneKey", 4)?;
        key.serialize_field("phone", &self.phone)?;
        key.serialize_field("address", &self.address)?;
        key.serialize_field("key", &self.key)?;
        key.serialize_field("expires_at", &self.expires_at.as_second())?;
        key.end()
    }
}

/// Makes a key for an iPhone that gets the bank's SMS of a card, or returns none when no card has the id. Each card has a
/// key of its own.
///
/// # Errors
///
/// Returns the errors of the database, and one when the application has no [`phone_routes`](crate::phone_routes).
pub async fn pair_iphone(card: &str, name: &str) -> laravel::Result<Option<IPhoneKey>> {
    let address = route!(phone_api::iphone).map_err(|_| no_address())?;
    if !cards().await?.iter().any(|one| one.id == card) {
        return Ok(None);
    }
    let key = Alphanumeric.sample_string(&mut rand::rng(), 32);
    let at = laravel::now();
    let expires_at = at.plus(KEY_LIFE_IN_HOURS.hours()).timestamp();
    let phone = all_devices()
        .insert_get_id(
            values! {
                name: name,
                key_hash: hash(key.as_bytes()),
                code_expires_at: expires_at.as_second(),
                cards: serde_json::to_string(&[card])?,
                created_at: at.clone(),
                updated_at: at,
            },
            "id",
        )
        .await?;

    Ok(Some(IPhoneKey {
        phone,
        address,
        key,
        expires_at,
    }))
}

/// Records what an iPhone sent, and returns what it was, with the status of a deposit. It returns none when no iPhone has
/// the key.
pub async fn hear(
    config: &CardToCardConfig,
    key: &str,
    message: &str,
    sender: String,
) -> laravel::Result<Option<(SmsKind, Option<DepositStatus>)>> {
    let cards = &cards().await?;
    let sender = &sender;
    let (heard, events) = transaction(async |_: &mut Transaction<'_>| {
        let at = laravel::now();
        let key_hash = hash(key.as_bytes());
        // The change keeps the row for this transaction, so that two messages of one moment follow each other.
        all_devices()
            .filter(col("key_hash").eq(key_hash.as_str()) & col("revoked_at").is_null())
            .filter(col("last_seen_at").is_not_null() | col("code_expires_at").ge(now()))
            .update(values! { last_seen_at: now(), updated_at: at.clone() })
            .await?;
        let phone: Option<Device> = devices().filter(col("key_hash").eq(key_hash)).first().await?;
        let Some(phone) = phone else {
            return Ok((None, Vec::new()));
        };
        let mut heard = Heard::parse(phone.heard.as_deref())?;
        let [card]: [String; 1] = serde_json::from_str(&phone.cards)?;
        let (kind, sms) = heard.sort(message, &config.sms_patterns, &card, cards);
        let mut events = Vec::new();
        let mut status = None;
        if let Some((sms, amount)) = sms {
            let sms_id = hash(format!("{message}\n{key}\n{at}").as_bytes());
            let (follows, proven) = heard.follow(&sms, amount, &sms_id);
            if sms.deposit {
                let report = Report {
                    sms_id,
                    card,
                    sender: sender.clone(),
                    amount,
                    balance_follows: follows,
                    received_at: now(),
                    payer_card: sms.payer_card,
                    payer_name: sms.payer_name,
                    hold: false,
                };
                let (became, happened) = report.store(config, phone.id).await?;
                status = Some(became);
                events.push(happened);
            }
            for sms_id in proven {
                events.push(prove(config, &sms_id).await?);
            }
        }
        heard.keep(phone.id).await?;

        Ok((Some((kind, status)), events))
    })
    .await?;
    for happened in events {
        tell(happened).await;
    }

    Ok(heard)
}

/// What is kept of an iPhone's messages. The app for Android keeps the same on the phone.
#[derive(Default, Serialize, Deserialize)]
#[serde(default)]
pub struct Heard {
    pub last: Option<SmsKind>,
    /// When each text of the last minutes came, by its hash.
    texts: BTreeMap<String, i64>,
    /// That of the last message whose balance followed.
    balance: Option<i64>,
    /// The messages that don't follow from it, the newest last.
    apart: Vec<Apart>,
}

/// Messages that follow each other, but not the balance. They begin with a forged message, with one that came too early, or
/// with the first one after a message that never came.
#[derive(Serialize, Deserialize)]
struct Apart {
    since: i64,
    /// The balance that its first message was added to.
    before: i64,
    balance: i64,
    /// Their SMS ids.
    deposits: Vec<String>,
}

impl Apart {
    fn then(mut self, mut next: Self) -> Self {
        self.deposits.append(&mut next.deposits);
        let old = self.deposits.len().saturating_sub(MOST_APART);
        self.deposits.drain(..old);

        Self {
            since: self.since.min(next.since),
            balance: next.balance,
            ..self
        }
    }
}

impl Heard {
    pub fn parse(stored: Option<&str>) -> laravel::Result<Self> {
        Ok(match stored {
            Some(stored) => serde_json::from_str(stored)?,
            None => Self::default(),
        })
    }

    async fn keep(&self, phone: i64) -> laravel::Result<()> {
        all_devices()
            .filter(col("id").eq(phone))
            .update(values! { heard: serde_json::to_string(self)? })
            .await?;

        Ok(())
    }

    /// What a message is, with what it says and its amount when money moved in the account of the card.
    fn sort(
        &mut self,
        message: &str,
        patterns: &[String],
        card: &str,
        cards: &[Card],
    ) -> (SmsKind, Option<(BankSms, i64)>) {
        let (kind, moved) = if message.is_empty() {
            (SmsKind::Test, None)
        } else {
            match sms::read(message, patterns) {
                None if !sms::may_be_deposit(message) => (SmsKind::Other, None),
                Some(sms) => match sms.amount.filter(|amount| *amount > 0) {
                    None => (SmsKind::Unreadable, None),
                    Some(_) if !belongs(&sms.account, card, cards) => (SmsKind::AnotherAccount, None),
                    Some(amount) if sms.deposit => (SmsKind::Deposit, Some((sms, amount))),
                    Some(amount) => (SmsKind::Withdrawal, Some((sms, amount))),
                },
                None => (SmsKind::Unreadable, None),
            }
        };
        if moved.is_some() {
            let at = now();
            self.texts.retain(|_, came| at - *came < REPEATED_WITHIN);
            let text = hash(message.as_bytes())[..16].to_owned();
            if self.texts.contains_key(&text) {
                return (SmsKind::Repeated, None);
            }
            self.texts.insert(text, at);
        }
        self.last = Some(kind);

        (kind, moved)
    }

    /// Whether the balance is the one before it with the amount, or none for the first message. Nobody can make a message
    /// that follows without knowing the balance. A balance that doesn't follow isn't trusted, and neither are those after
    /// it, until the message between them comes or a person confirms one of them. It returns also the deposits that this
    /// message shows to be true.
    fn follow(&mut self, sms: &BankSms, amount: i64, sms_id: &str) -> (Option<bool>, Vec<String>) {
        let Some(last) = self.balance else {
            self.balance = sms.balance;
            return (None, Vec::new());
        };
        let Some(balance) = sms.balance else {
            return (Some(false), Vec::new());
        };
        let mut one = Apart {
            since: now(),
            before: if sms.deposit {
                balance - amount
            } else {
                balance + amount
            },
            balance,
            deposits: if sms.deposit {
                vec![sms_id.to_owned()]
            } else {
                Vec::new()
            },
        };
        if one.before == last {
            return (Some(true), self.go_on(balance));
        }
        if let Some(place) = self.apart.iter().position(|apart| apart.balance == one.before) {
            one = self.apart.remove(place).then(one);
        }
        if let Some(place) = self.apart.iter().position(|apart| apart.before == one.balance) {
            one = one.then(self.apart.remove(place));
        }
        self.apart.push(one);
        if self.apart.len() > MOST_APART {
            self.apart.remove(0);
        }

        (Some(false), Vec::new())
    }

    /// Takes the messages that came before the one that they follow, and returns their deposits.
    fn go_on(&mut self, mut balance: i64) -> Vec<String> {
        let mut proven = Vec::new();
        let at = now();
        while let Some(place) = self
            .apart
            .iter()
            .position(|apart| apart.before == balance && at - apart.since < LATE_WITHIN)
        {
            let next = self.apart.remove(place);
            balance = next.balance;
            proven.extend(next.deposits);
        }
        self.balance = Some(balance);

        proven
    }
}

/// Whether an account that a message names is that of the card. Without a name, or while the card has no account, nobody
/// can tell, so it is.
fn belongs(account: &str, id: &str, cards: &[Card]) -> bool {
    let Some(card) = cards.iter().find(|card| card.id == id) else {
        return true;
    };

    account.is_empty()
        || card.has(account)
        || (card.account.is_empty() && card.sheba.is_empty() && !cards.iter().any(|card| card.has(account)))
}

/// Goes on from the balance of a deposit that a person confirmed.
pub async fn trust(phone: i64, sms_id: &str) -> laravel::Result<()> {
    let phone: Option<Device> = devices()
        .filter(col("id").eq(phone) & col("key_hash").is_not_null())
        .lock_for_update()
        .first()
        .await?;
    let Some(phone) = phone else {
        return Ok(());
    };
    let mut heard = Heard::parse(phone.heard.as_deref())?;
    let place = heard
        .apart
        .iter()
        .position(|apart| apart.deposits.iter().any(|id| id == sms_id));
    if let Some(place) = place {
        let balance = heard.apart.remove(place).balance;
        heard.go_on(balance);
        heard.keep(phone.id).await?;
    }

    Ok(())
}
