//! What the app asks. Every answer has the server's time, by which the app corrects its own.

use laravel::http::middleware::{PreventRequestForgery, Throttle};
use laravel::prelude::*;
use laravel::task;
use serde::Deserialize;
use serde_json::{Value, json};

use crate::cards::known_cards;
use crate::config::{CardToCardConfig, ConfirmedBy, settings};
use crate::deposits::{self, Report};
use crate::iphone::hear;
use crate::phones::{PHONE_CLOCK, Refused, authenticate, connect, phones_of, seen};
use crate::{NAME, automatic, cards, now, revoke, set_automatic};

/// Adds what the app on the phone and the Shortcut of an iPhone ask. The address is the one that phones are connected to,
/// so don't change it later. Call it in the application's routes without a session, because phones have none:
///
/// ```
/// use laravel::prelude::*;
///
/// pub fn routes(route: &mut Router) {
///     route.prefix("/card-to-card").group(laravel_card_to_card::phone_routes);
/// }
/// ```
pub fn phone_routes(route: &mut Router) {
    route.without_middleware::<PreventRequestForgery>().group(|route| {
        route.get("/", home);
        route
            .post("/app/pair", pair)
            .middleware(Throttle::per_minute(10).bucket("card-to-card-pair"));
        route.post("/iphone", iphone);
        route.post("/app/{action}", answer);
    });
}

/// Tells the app that the address is right.
pub async fn home() -> Json<Value> {
    Json(json!({ NAME: 1 }))
}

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
    let mut about = shop(&settings().await?).await?;
    about["device"] = id.into();

    Ok(respond(200, about))
}

/// What the Shortcut of an iPhone sends. It may send another type than a text, such as null.
#[derive(Deserialize)]
struct Sent {
    #[serde(default)]
    key: Value,
    #[serde(default)]
    text: Value,
    #[serde(default)]
    sender: Value,
}

/// Takes one SMS of an iPhone. Wrong keys aren't counted, because nobody can guess one, and a refused SMS of the shop
/// would be lost.
pub async fn iphone(request: Request) -> laravel::Result<Response> {
    let Ok(sent) = serde_json::from_slice::<Sent>(&content(&request)) else {
        return Ok(respond(422, json!({ "error": "invalid" })));
    };
    let config = settings().await?;
    let text = |value: &Value| value.as_str().unwrap_or_default().to_owned();
    let (key, message) = (text(&sent.key), text(&sent.text));
    let sender = text(&sent.sender).trim().replace('\0', "").chars().take(50).collect();
    let heard = task::spawn(async move { hear(&config, &key, &message, sender).await }).await??;

    Ok(match heard {
        Some((sms, status)) => respond(200, json!({ "sms": sms, "status": status })),
        None => respond(401, json!({ "error": "unauthorized" })),
    })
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
    let config = settings().await?;
    if config.confirm == ConfirmedBy::Application
        && matches!(action, Action::Confirm | Action::Dismiss | Action::Automatic)
    {
        return Ok(respond(403, json!({ "error": "application" }))); // the phone only reports
    }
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
    let result = task::spawn(command.run(config, phone)).await??;

    Ok(respond(200, result))
}

/// The fields of all the actions. Each uses its own.
#[derive(Deserialize)]
struct Input {
    cards: Option<Vec<String>>,
    deposits: Option<Vec<Report>>,
    sms_id: Option<String>,
    ours: Option<bool>,
    on: Option<bool>,
    payment: Option<i64>,
    deposit: Option<i64>,
}

/// An action with the fields that it needs.
enum Command {
    Sync { cards: Vec<String> },
    Deposits(Vec<Report>),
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
            Action::Deposits => match self.deposits.map(storable) {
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

/// `PostgreSQL` stores no NUL, and one such text must not keep back the deposits after it.
fn storable(mut deposits: Vec<Report>) -> Vec<Report> {
    for deposit in &mut deposits {
        deposit.sender.retain(|letter| letter != '\0');
        if let Some(name) = &mut deposit.payer_name {
            name.retain(|letter| letter != '\0');
        }
        deposit.payer_name = deposit.payer_name.take().filter(|name| !name.is_empty());
    }

    deposits
}

/// The first field of a deposit that can't be right.
fn wrong(deposit: &Report, known_card: bool) -> Option<&'static str> {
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
    } else if deposit
        .payer_card
        .as_deref()
        .is_some_and(|digits| !is_last_four(digits))
    {
        Some("payer_card")
    } else if deposit
        .payer_name
        .as_deref()
        .is_some_and(|name| !(1..=100).contains(&name.chars().count()))
    {
        Some("payer_name")
    } else {
        None
    }
}

fn is_sms_id(text: &str) -> bool {
    text.len() == 64 && text.bytes().all(|byte| matches!(byte, b'0'..=b'9' | b'a'..=b'f'))
}

fn is_last_four(text: &str) -> bool {
    text.len() == 4 && text.bytes().all(|byte| byte.is_ascii_digit())
}

impl Command {
    async fn run(self, config: CardToCardConfig, phone: i64) -> laravel::Result<Value> {
        let done = match self {
            Self::Sync { cards } => {
                // Only a sync counts as a word from the phone, because the app sends all earlier deposits before it.
                seen(phone, &cards).await?;
                return shop(&config).await;
            }
            Self::Deposits(deposits) => {
                let mut results = Vec::new();
                for deposit in deposits {
                    // After an error the app sends all of them again, and each counts once.
                    let status = deposit.add(&config, phone).await?;
                    results.push(json!({ "sms_id": deposit.sms_id, "status": status }));
                }
                return Ok(json!({ "deposits": results }));
            }
            Self::Inbox => return deposits::inbox(&config).await,
            Self::Automatic { on } => {
                set_automatic(on).await?;
                return shop(&config).await;
            }
            Self::Settle { sms_id, ours } => deposits::settle(&config, &sms_id, ours).await?,
            Self::Confirm { payment, deposit } => deposits::confirm_in_app(phone, payment, deposit).await?,
            Self::Dismiss { deposit } => deposits::dismiss_in_app(phone, deposit).await?,
            Self::Leave => revoke(phone).await?,
        };

        Ok(json!({ "done": done }))
    }
}

/// What the app shows of this site.
async fn shop(config: &CardToCardConfig) -> laravel::Result<Value> {
    let cards: Vec<_> = cards()
        .await?
        .iter()
        .map(|card| json!({ "id": card.id, "number": card.masked(), "holder": card.holder, "bank": card.bank }))
        .collect();

    Ok(json!({
        "shop": config.shop,
        "logo": config.logo,
        "confirm": config.confirm,
        "automatic": config.confirm == ConfirmedBy::Phone && automatic().await?,
        "phones": phones_of(config).await?.len(),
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
