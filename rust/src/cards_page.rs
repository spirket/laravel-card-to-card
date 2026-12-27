use laravel::prelude::*;
use laravel::view::Html;
use serde::Serialize;
use serde_json::json;

use crate::card::grouped;
use crate::cards::is_changeable;
use crate::config::settings;
use crate::pay_page::{persian, private};
use crate::phones_page::{signed_in, unstored};
use crate::{Card, CardError, NAME, Phone, add_card, cards, change_card, phones, remove_card};

/// Adds the page where a manager adds cards and removes them. Call it in the application's web routes, with its own path
/// and middleware:
///
/// ```
/// use laravel::auth::Authenticate;
/// use laravel::prelude::*;
///
/// pub fn routes(route: &mut Router) {
///     route.prefix("/admin/cards").middleware(Authenticate).group(laravel_card_to_card::cards_page);
/// }
/// ```
///
/// Everyone who can open it decides where the customers' money goes, so add a middleware that lets only managers in:
/// `Authenticate` alone isn't enough on a site whose customers sign in.
pub fn cards_page(route: &mut Router) {
    route.get("/", index);
    route.post("/", store);
    route.put("/{card}", update);
    route.delete("/{card}", destroy);
}

/// A card as the page and its JSON show it.
#[derive(Serialize)]
struct Listed {
    id: String,
    number: String,
    holder: String,
    bank: String,
    account: String,
    sheba: String,
    changeable: bool,
    /// Whether a phone has the card's SMS: `online`, `away`, or `none`.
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

        Self {
            changeable: is_changeable(&card.id),
            phone,
            id: card.id,
            number: card.number,
            holder: card.holder,
            bank: card.bank,
            account: card.account,
            sheba: card.sheba,
        }
    }
}

async fn index(request: Request) -> laravel::Result<Response> {
    signed_in(&request).await?;
    let phones = phones().await?;
    let list: Vec<_> = cards()
        .await?
        .into_iter()
        .map(|card| Listed::new(card, &phones))
        .collect();
    if request.wants_json() {
        return Ok(unstored(json!({ "cards": list })));
    }
    let settings = settings().await?;
    let config = &settings.0;
    let shown: Vec<_> = list
        .iter()
        .map(|card| {
            json!({
                "id": card.id,
                "written": persian(&grouped(&card.number)),
                "holder": card.holder,
                "bank": card.bank,
                "changeable": card.changeable,
                "phone": card.phone,
            })
        })
        .collect();
    let page = view(
        format!("{NAME}::cards"),
        data! {
            shop => config.shop,
            logo => config.logo,
            cards => shown,
            list,
            base => request.uri().path().trim_end_matches('/'),
        },
    )
    .with_html("style", Html::raw(include_str!("../resources/phones.css")))
    .with_html("script", Html::raw(include_str!("../resources/cards.js")));

    Ok(private(page).into_response())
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

fn refused(wrong: CardError) -> Response {
    unstored(json!({ "field": wrong.field(), "taken": wrong == CardError::Taken })).with_status(422)
}

async fn store(request: Request) -> laravel::Result<Response> {
    signed_in(&request).await?;
    let asked: Written = request.parse()?;

    Ok(match add_card(asked.card(String::new())).await? {
        Ok(card) => unstored(Listed::new(card, &phones().await?)).with_status(201),
        Err(wrong) => refused(wrong),
    })
}

async fn update(Params(id): Params<String>, request: Request) -> laravel::Result<Response> {
    signed_in(&request).await?;
    let asked: Written = request.parse()?;

    Ok(match change_card(asked.card(id)).await? {
        Ok(done) => unstored(json!({ "done": done })),
        Err(wrong) => refused(wrong),
    })
}

async fn destroy(Params(id): Params<String>, request: Request) -> laravel::Result<Response> {
    signed_in(&request).await?;

    Ok(unstored(json!({ "done": remove_card(&id).await? })))
}
