//! What the app asks. Every answer has the server's time, by which the app corrects its own.

use laravel::prelude::*;
use laravel::task;
use serde::Deserialize;
use serde_json::{Value, json};

use crate::cards::known_cards;
use crate::config::settings;
use crate::payments::{self, Deposit};
use crate::phones::{self, PHONE_CLOCK, Refused, authenticate, connect, seen};
use crate::{automatic, cards, now, revoke, set_automatic};

#[derive(Deserialize)]
struct Pairing {
    code: String,
    public_key: String,
}

pub async fn pair(request: Request) -> laravel::Result<Response> {
    let id = match serde_json::from_slice::<Pairing>(&content(&request)) {
        Ok(asked) => connect(&asked.code, &asked.public_key).await?,
        Err(_) => None,
    };
    let Some(id) = id else {
        return Ok(respond(422, json!({ "error": "code" })));
    };
    let mut about = shop().await?;
    about["device"] = id.into();

    Ok(respond(200, about))
}

/// What a phone can ask.
#[derive(Clone, Copy, Debug, Deserialize)]
#[serde(rename_all = "lowercase")]
pub enum Action {
    Sync,
    Deposits,
    Settle,
    Inbox,
    Confirm,
    Dismiss,
    Automatic,
    Leave,
}

impl Action {
    /// The last part of the address, which the phone signs.
    const fn name(self) -> &'static str {
        match self {
            Self::Sync => "sync",
            Self::Deposits => "deposits",
            Self::Settle => "settle",
            Self::Inbox => "inbox",
            Self::Confirm => "confirm",
            Self::Dismiss => "dismiss",
            Self::Automatic => "automatic",
            Self::Leave => "leave",
        }
    }
}

pub async fn answer(Params(action): Params<Action>, request: Request) -> laravel::Result<Response> {
    let body = content(&request);
    let phone = match authenticate(&request, action.name(), &body).await? {
        Ok(phone) => phone,
        Err(Refused::Clock) => return Ok(respond(409, json!({ "error": "clock" }))),
        Err(Refused::Unauthorized) => return Ok(respond(401, json!({ "error": "unauthorized" }))),
    };
    let input = if body.is_empty() { &b"{}"[..] } else { &body };
    let command = match serde_json::from_slice::<Input>(input) {
        Ok(input) => input.checked(action).await?,
        Err(_) => Err("body"),
    };
    let command = match command {
        Ok(command) => command,
        Err(field) => return Ok(respond(422, json!({ "error": "invalid", "fields": [field] }))),
    };
    // A phone that hangs up must not stop the listeners of a confirmed payment, so the work has its own task.
    let result = task::spawn(command.run(phone)).await??;

    Ok(respond(200, result))
}

/// The fields of all the actions. Each uses its own.
#[derive(Deserialize)]
struct Input {
    cards: Option<Vec<String>>,
    deposits: Option<Vec<Deposit>>,
    sms_id: Option<String>,
    ours: Option<bool>,
    on: Option<bool>,
    payment: Option<i64>,
    deposit: Option<i64>,
}

/// An action with the fields that it needs.
enum Command {
    Sync { cards: Vec<String> },
    Deposits(Vec<Deposit>),
    Settle { sms_id: String, ours: bool },
    Inbox,
    Confirm { payment: i64, deposit: Option<i64> },
    Dismiss { deposit: i64 },
    Automatic { on: bool },
    Leave,
}

impl Input {
    /// The command, or the first field that the action can't use.
    async fn checked(self, action: Action) -> laravel::Result<Result<Command, &'static str>> {
        let known = match action {
            Action::Sync | Action::Deposits => known_cards().await?,
            _ => Vec::new(),
        };

        Ok(match action {
            Action::Sync => self
                .cards
                .filter(|cards| cards.len() <= 50)
                .map(|mut cards| {
                    // The phone keeps the SMS of a card that was removed, and must not go silent for the other cards.
                    cards.retain(|card| known.contains(card));
                    Command::Sync { cards }
                })
                .ok_or("cards"),
            Action::Deposits => match self.deposits {
                Some(deposits) if (1..=100).contains(&deposits.len()) => deposits
                    .iter()
                    .find_map(|deposit| wrong(deposit, known.contains(&deposit.card)))
                    .map_or(Ok(Command::Deposits(deposits)), Err),
                _ => Err("deposits"),
            },
            Action::Settle => match (self.sms_id.filter(|id| is_sms_id(id)), self.ours) {
                (Some(sms_id), Some(ours)) => Ok(Command::Settle { sms_id, ours }),
                (None, _) => Err("sms_id"),
                _ => Err("ours"),
            },
            Action::Inbox => Ok(Command::Inbox),
            Action::Confirm => self
                .payment
                .map(|payment| Command::Confirm {
                    payment,
                    deposit: self.deposit,
                })
                .ok_or("payment"),
            Action::Dismiss => self
                .deposit
                .map(|deposit| Command::Dismiss { deposit })
                .ok_or("deposit"),
            Action::Automatic => self.on.map(|on| Command::Automatic { on }).ok_or("on"),
            Action::Leave => Ok(Command::Leave),
        })
    }
}

/// The first field of a deposit that can't be right.
fn wrong(deposit: &Deposit, known_card: bool) -> Option<&'static str> {
    if !is_sms_id(&deposit.sms_id) {
        Some("sms_id")
    } else if !known_card {
        Some("card")
    } else if !(1..=50).contains(&deposit.sender.chars().count()) {
        Some("sender")
    } else if !(1..=1_000_000_000_000_000).contains(&deposit.amount) {
        Some("amount")
    } else if !(1..=now() + PHONE_CLOCK).contains(&deposit.received_at) {
        Some("received_at")
    } else {
        None
    }
}

fn is_sms_id(text: &str) -> bool {
    text.len() == 64 && text.bytes().all(|byte| matches!(byte, b'0'..=b'9' | b'a'..=b'f'))
}

impl Command {
    async fn run(self, phone: i64) -> laravel::Result<Value> {
        let done = match self {
            Self::Sync { cards } => {
                // Only a sync counts as a word from the phone, because the app sends all earlier deposits before it.
                seen(phone, &cards).await?;
                return shop().await;
            }
            Self::Deposits(deposits) => {
                let mut results = Vec::new();
                for deposit in deposits {
                    // After an error the app sends all of them again, and each counts once.
                    let status = deposit.add(phone).await?;
                    results.push(json!({ "sms_id": deposit.sms_id, "status": status }));
                }
                return Ok(json!({ "deposits": results }));
            }
            Self::Inbox => return payments::inbox().await,
            Self::Automatic { on } => {
                set_automatic(on).await?;
                return shop().await;
            }
            Self::Settle { sms_id, ours: true } => payments::settle(&sms_id).await?,
            Self::Settle { sms_id, ours: false } => payments::not_ours(&sms_id).await?,
            Self::Confirm { payment, deposit } => payments::confirm(payment, deposit).await?,
            Self::Dismiss { deposit } => payments::not_a_payment(deposit).await?,
            Self::Leave => revoke(phone).await?,
        };

        Ok(json!({ "done": done }))
    }
}

/// What the app shows of this site.
async fn shop() -> laravel::Result<Value> {
    let settings = settings().await?;
    let config = &settings.0;
    let cards: Vec<_> = cards()
        .await?
        .iter()
        .map(|card| json!({ "id": card.id, "number": card.masked(), "holder": card.holder, "bank": card.bank }))
        .collect();

    Ok(json!({
        "shop": config.shop,
        "logo": config.logo,
        "automatic": automatic().await?,
        "phones": phones::phones().await?.len(),
        "cards": cards,
        "sms_patterns": config.sms_patterns,
    }))
}

/// The body as the phone signed it.
fn content(request: &Request) -> Vec<u8> {
    request.content().map(|body| body.to_vec()).unwrap_or_default()
}

fn respond(status: u16, mut data: Value) -> Response {
    data["time"] = now().into();

    Json(data).with_status(status).into_response()
}
