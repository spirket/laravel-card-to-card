use laravel::auth::Authenticatable;
use laravel::http::middleware::{PreventRequestForgery, Throttle};
use laravel::prelude::*;
use serde::Serialize;
use serde_json::{Value, json};

use crate::{
    Card, CardError, Decision, DepositStatus, Phone, add_card, cards, change_card, claim, confirm, confirm_payment,
    connected, deposits, pair, pair_iphone, payment, phones, reject, remove_card, revoke, waiting,
};

/// Adds what the customer's page asks, by the payment's long token: `GET /payments/{token}`, and
/// `POST /payments/{token}/claim`. They need no session and no CSRF token.
pub fn payment_routes(route: &mut Router) {
    route.without_middleware::<PreventRequestForgery>().group(|route| {
        route.get("/payments/{token}", show_payment);
        route.post("/payments/{token}/claim", claim_payment);
    });
}

async fn show_payment(Params(token): Params<String>) -> laravel::Result<Response> {
    Ok(unstored(payment(&token).await?.or_abort(404)?))
}

async fn claim_payment(Params(token): Params<String>) -> laravel::Result<Response> {
    claim(&token).await?;

    show_payment(Params(token)).await
}

/// Adds a JSON API for the shop's manager: the cards, the phones, and the payments and deposits that wait for a decision.
/// `U` is the user of the application, whose id is kept with each decision. Call it in the application's web routes, with
/// its own path and middleware:
///
/// ```
/// use laravel::auth::{Authenticatable, Authenticate};
/// use laravel::prelude::*;
///
/// pub fn routes<User: Authenticatable>(route: &mut Router) {
///     route.prefix("/admin/card-to-card").middleware(Authenticate).group(laravel_card_to_card::routes::<User>);
/// }
/// ```
///
/// Everyone who can use it decides where the customers' money goes and can confirm payments, so add a middleware that lets
/// only managers in: `Authenticate` alone isn't enough on a site whose customers sign in.
pub fn routes<U: Authenticatable>(route: &mut Router) {
    route.get("/cards", list_cards);
    route.post("/cards", new_card);
    route.put("/cards/{card}", update_card);
    route.delete("/cards/{card}", delete_card);
    route.get("/payments", list_payments);
    route.post("/payments/{payment}/confirm", confirm_by_id::<U>);
    route.get("/deposits", list_deposits);
    route.post("/deposits/{deposit}/confirm", confirm_deposit::<U>);
    route.post("/deposits/{deposit}/reject", reject_deposit::<U>);
    route.get("/phones", list_phones);
    route
        .post("/phones", new_phone)
        .middleware(Throttle::per_minute(10).bucket("card-to-card-pair"));
    route
        .post("/iphones", new_iphone)
        .middleware(Throttle::per_minute(10).bucket("card-to-card-pair"));
    route.get("/phones/{phone}", show_phone);
    route.delete("/phones/{phone}", delete_phone);
}

/// A second guard, for a site that forgot its own middleware. It can't know which users are managers.
async fn signed_in(request: &Request) -> laravel::Result<()> {
    laravel::abort_unless(request.authenticated().await?, 403)
}

fn unstored(data: impl Serialize) -> Response {
    Json(data).with_header("cache-control", "no-store").into_response()
}

/// Answers to a `DELETE`.
fn removed(done: bool) -> laravel::Result<Response> {
    laravel::abort_unless(done, 404)?;

    Ok(StatusCode::NO_CONTENT.into_response())
}

/// Answers to a decision, which somebody else may have made before.
fn decided(done: bool) -> Response {
    if done {
        StatusCode::NO_CONTENT.into_response()
    } else {
        unstored(json!({ "message": "It was already decided, or there is no such one." })).with_status(409)
    }
}

/// Who decides, to keep with the deposit.
async fn decider<U: Authenticatable>(request: &Request) -> laravel::Result<Option<String>> {
    signed_in(request).await?;
    let id = match request.user::<U>().await? {
        Some(user) => serde_json::to_value(user.auth_id())?,
        None => return Ok(None),
    };

    Ok(Some(match id {
        Value::String(id) => id,
        id => id.to_string(),
    }))
}

fn refused(wrong: CardError) -> Response {
    let taken = wrong == CardError::Taken;

    unstored(json!({ "message": wrong.to_string(), "field": wrong.field(), "taken": taken })).with_status(422)
}

/// A card with whether a phone has its SMS: `online`, `away`, or `none`.
#[derive(Serialize)]
struct Listed {
    #[serde(flatten)]
    card: Card,
    phone: &'static str,
}

impl Listed {
    fn new(card: Card, phones: &[Phone]) -> Self {
        let mut phones = phones.iter().filter(|phone| phone.cards.contains(&card.id)).peekable();
        let phone = if phones.peek().is_none() {
            "none"
        } else if phones.any(|phone| phone.online) {
            "online"
        } else {
            "away"
        };

        Self { card, phone }
    }
}

async fn list_cards(request: Request) -> laravel::Result<Response> {
    signed_in(&request).await?;
    let phones = phones().await?;
    let cards = cards().await?.into_iter().map(|card| Listed::new(card, &phones));

    Ok(unstored(json!({ "cards": cards.collect::<Vec<_>>() })))
}

/// What the manager wrote.
#[laravel::input]
struct Written {
    number: Option<String>,
    holder: Option<String>,
    bank: Option<String>,
    account: Option<String>,
    sheba: Option<String>,
}

impl Written {
    fn card(self, id: String) -> Card {
        Card {
            id,
            number: self.number.unwrap_or_default(),
            holder: self.holder.unwrap_or_default(),
            bank: self.bank.unwrap_or_default(),
            account: self.account.unwrap_or_default(),
            sheba: self.sheba.unwrap_or_default(),
        }
    }
}

async fn new_card(request: Request) -> laravel::Result<Response> {
    signed_in(&request).await?;
    let asked: Written = request.parse()?;

    Ok(match add_card(asked.card(String::new())).await? {
        Ok(card) => unstored(Listed::new(card, &phones().await?)).with_status(201),
        Err(wrong) => refused(wrong),
    })
}

async fn update_card(Params(id): Params<String>, request: Request) -> laravel::Result<Response> {
    signed_in(&request).await?;
    let asked: Written = request.parse()?;

    match change_card(asked.card(id.clone())).await? {
        Ok(done) => laravel::abort_unless(done, 404)?,
        Err(wrong) => return Ok(refused(wrong)),
    }
    let card = cards().await?.into_iter().find(|card| card.id == id).or_abort(404)?;

    Ok(unstored(Listed::new(card, &phones().await?)))
}

async fn delete_card(Params(id): Params<String>, request: Request) -> laravel::Result<Response> {
    signed_in(&request).await?;

    removed(remove_card(&id).await?)
}

async fn list_phones(request: Request) -> laravel::Result<Response> {
    signed_in(&request).await?;

    Ok(unstored(json!({ "phones": phones().await? })))
}

#[laravel::input]
struct NewPhone {
    name: Option<String>,
}

/// Answers with the code. Only the answer to a POST has it, so that no browser or proxy keeps it.
async fn new_phone(request: Request) -> laravel::Result<Response> {
    signed_in(&request).await?;
    let asked: NewPhone = request.parse()?;
    let name = written(asked.name, 50);
    let link = pair(name.as_deref().unwrap_or("Phone")).await?;

    Ok(unstored(link).with_status(201))
}

#[laravel::input]
struct NewIPhone {
    name: Option<String>,
    card: Option<String>,
}

/// Answers with the key, as [`new_phone`] does with the code.
async fn new_iphone(request: Request) -> laravel::Result<Response> {
    signed_in(&request).await?;
    let asked: NewIPhone = request.parse()?;
    let name = written(asked.name, 50);
    let key = pair_iphone(&asked.card.unwrap_or_default(), name.as_deref().unwrap_or("iPhone")).await?;

    Ok(match key {
        Some(key) => unstored(key).with_status(201),
        None => unstored(json!({ "message": "no card has this id", "field": "card" })).with_status(422),
    })
}

async fn show_phone(Params(phone): Params<i64>, request: Request) -> laravel::Result<Response> {
    signed_in(&request).await?;

    Ok(unstored(json!({ "connected": connected(phone).await? })))
}

async fn delete_phone(Params(phone): Params<i64>, request: Request) -> laravel::Result<Response> {
    signed_in(&request).await?;

    removed(revoke(phone).await?)
}

/// The text without the spaces around it, and not longer than `most` letters, or none when nothing is written.
fn written(text: Option<String>, most: usize) -> Option<String> {
    let text: String = text?.trim().chars().take(most).collect();

    (!text.is_empty()).then_some(text)
}

async fn list_payments(request: Request) -> laravel::Result<Response> {
    signed_in(&request).await?;

    Ok(unstored(json!({ "payments": waiting().await? })))
}

#[laravel::query]
struct Asked {
    status: Option<String>,
}

async fn list_deposits(Query(asked): Query<Asked>, request: Request) -> laravel::Result<Response> {
    signed_in(&request).await?;
    let status = match asked.status.filter(|status| !status.is_empty()) {
        Some(status) => match serde_json::from_value::<DepositStatus>(status.into()) {
            Ok(status) => Some(status),
            Err(_) => {
                let wrong = json!({ "message": "no deposit has this status", "field": "status" });

                return Ok(unstored(wrong).with_status(422));
            }
        },
        None => None,
    };

    Ok(unstored(json!({ "deposits": deposits(status).await? })))
}

#[laravel::input]
struct Decided {
    payment: Option<String>,
    reason: Option<String>,
}

async fn confirm_deposit<U: Authenticatable>(
    Params(deposit): Params<i64>,
    request: Request,
) -> laravel::Result<Response> {
    let by = decider::<U>(&request).await?;
    let asked: Decided = request.parse()?;
    let decision = Decision {
        payment_id: asked.payment.filter(|id| !id.is_empty()),
        by,
        ..Decision::default()
    };

    Ok(decided(confirm(deposit, decision).await?))
}

async fn reject_deposit<U: Authenticatable>(
    Params(deposit): Params<i64>,
    request: Request,
) -> laravel::Result<Response> {
    let by = decider::<U>(&request).await?;
    let asked: Decided = request.parse()?;
    let decision = Decision {
        by,
        reason: written(asked.reason, 500),
        ..Decision::default()
    };

    Ok(decided(reject(deposit, decision).await?))
}

async fn confirm_by_id<U: Authenticatable>(
    Params(payment): Params<String>,
    request: Request,
) -> laravel::Result<Response> {
    let by = decider::<U>(&request).await?;

    Ok(decided(confirm_payment(&payment, by.as_deref()).await?))
}
