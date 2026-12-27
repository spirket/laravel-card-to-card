use laravel::http::middleware::Throttle;
use laravel::prelude::*;
use serde::Serialize;
use serde_json::json;

use crate::{Card, CardError, Phone, add_card, cards, change_card, connected, pair, phones, remove_card, revoke};

/// Adds a JSON API for the shop's manager: `GET` and `POST /cards`, `PUT` and `DELETE /cards/{card}`, `GET` and
/// `POST /phones`, and `GET` and `DELETE /phones/{phone}`. Call it in the application's web routes, with its own path and
/// middleware:
///
/// ```
/// use laravel::auth::Authenticate;
/// use laravel::prelude::*;
///
/// pub fn routes(route: &mut Router) {
///     route.prefix("/admin/card-to-card").middleware(Authenticate).group(laravel_card_to_card::routes);
/// }
/// ```
///
/// Everyone who can use it decides where the customers' money goes and can confirm payments, so add a middleware that lets
/// only managers in: `Authenticate` alone isn't enough on a site whose customers sign in.
pub fn routes(route: &mut Router) {
    route.get("/cards", list_cards);
    route.post("/cards", new_card);
    route.put("/cards/{card}", update_card);
    route.delete("/cards/{card}", delete_card);
    route.get("/phones", list_phones);
    route
        .post("/phones", new_phone)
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

fn done(done: bool) -> Response {
    unstored(json!({ "done": done }))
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

    Ok(change_card(asked.card(id)).await?.map_or_else(refused, done))
}

async fn delete_card(Params(id): Params<String>, request: Request) -> laravel::Result<Response> {
    signed_in(&request).await?;

    Ok(done(remove_card(&id).await?))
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
    let name: String = asked.name.unwrap_or_default().trim().chars().take(50).collect();
    let link = pair(if name.is_empty() { "Phone" } else { &name }).await?;

    Ok(unstored(link).with_status(201))
}

async fn show_phone(Params(phone): Params<i64>, request: Request) -> laravel::Result<Response> {
    signed_in(&request).await?;

    Ok(unstored(json!({ "connected": connected(phone).await? })))
}

async fn delete_phone(Params(phone): Params<i64>, request: Request) -> laravel::Result<Response> {
    signed_in(&request).await?;

    Ok(done(revoke(phone).await?))
}
