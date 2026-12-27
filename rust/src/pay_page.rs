use laravel::prelude::*;
use laravel::view::{Html, View};
use serde::{Deserialize, Serialize};
use serde_json::json;

use crate::card;
use crate::config::settings;
use crate::payments::{self, StoredPayment, by_token};
use crate::{NAME, cards, now};

/// Tells the app that the address is right.
pub async fn home() -> Json<serde_json::Value> {
    Json(json!({ NAME: 1 }))
}

/// The pages' own fonts, with only the letters that they need.
#[derive(Deserialize)]
pub enum Font {
    #[serde(rename = "lalezar.woff2")]
    Lalezar,
    #[serde(rename = "vazirmatn.woff2")]
    Vazirmatn,
}

pub async fn font(Params(font): Params<Font>) -> Response {
    let content: &[u8] = match font {
        Font::Lalezar => include_bytes!("../resources/fonts/lalezar.woff2"),
        Font::Vazirmatn => include_bytes!("../resources/fonts/vazirmatn.woff2"),
    };

    content
        .with_headers([
            ("content-type", "font/woff2"),
            ("cache-control", "public, max-age=31536000, immutable"),
        ])
        .into_response()
}

/// What the page asks for every few seconds.
#[derive(Serialize)]
struct State {
    paid: bool,
    claimed: bool,
    seconds_left: i64,
}

impl From<&StoredPayment> for State {
    fn from(payment: &StoredPayment) -> Self {
        Self {
            paid: payment.paid(),
            claimed: payment.claimed_at.is_some(),
            seconds_left: (payment.expires_at - now()).max(0),
        }
    }
}

/// The page where the customer sees the cards and the amount, and waits for the bank's SMS.
pub async fn show(Params(token): Params<String>) -> laravel::Result<View> {
    let payment = by_token(&token).await?.or_abort(404)?;
    let settings = settings().await?;
    let config = &settings.0;
    let shown = payment.cards();
    // A card that was removed after the payment started isn't shown.
    let cards: Vec<_> = cards()
        .await?
        .iter()
        .filter(|card| shown.contains(&card.id))
        .map(|card| {
            json!({
                "number": card.number,
                "holder": card.holder,
                "bank": card.bank,
                "written": persian(&card::grouped(&card.number)),
                "account": card.account,
                "written_account": persian(&card.account),
                "sheba": card.sheba,
                "written_sheba": persian(&card::grouped(&card.sheba)),
            })
        })
        .collect();
    laravel::abort_if(cards.is_empty(), 404)?;
    let amount = grouped(payment.payable);
    let same = same_part(&grouped(payment.amount), &amount);
    let page = json!({
        "urls": { "status": route!(status, &token)?, "claim": route!(claim, &token)? },
        "state": State::from(&payment),
        "total": payment.expires_at - payment.started_at,
    });
    let page = view(
        format!("{NAME}::pay"),
        data! {
            shop => config.shop,
            logo => config.logo,
            several => cards.len() > 1,
            cards,
            rials => payment.payable,
            tomans => persian(&grouped(payment.payable / 10)),
            same => persian(same),
            mark => persian(&amount[same.len()..]),
            length => amount.len(),
            back => back(&payment),
            page,
        },
    )
    .with_html("style", Html::raw(include_str!("../resources/pay.css")))
    .with_html("script", Html::raw(include_str!("../resources/pay.js")));

    Ok(private(page).with_header("referrer-policy", "same-origin"))
}

pub async fn status(Params(token): Params<String>) -> laravel::Result<Response> {
    let payment = by_token(&token).await?.or_abort(404)?;

    Ok(Json(State::from(&payment))
        .with_header("cache-control", "no-store")
        .into_response())
}

pub async fn claim(Params(token): Params<String>) -> laravel::Result<Response> {
    payments::claim(&token).await?;

    status(Params(token)).await
}

/// The start of the written amount that is the same as the order's. The digits after it make the payment known.
fn same_part<'a>(ordered: &str, written: &'a str) -> &'a str {
    if ordered.len() != written.len() {
        return "";
    }
    let same = ordered.bytes().zip(written.bytes()).take_while(|(a, b)| a == b).count();

    &written[..same]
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

/// Keeps a page out of caches, search engines, and frames.
pub fn private(page: View) -> View {
    page.with_headers([
        ("cache-control", "no-store"),
        ("x-robots-tag", "noindex"),
        ("x-frame-options", "DENY"),
    ])
}

/// A number with a comma after each three digits.
fn grouped(number: i64) -> String {
    let digits = number.to_string();
    let mut text = String::new();
    for (place, digit) in digits.char_indices() {
        if place > 0 && (digits.len() - place).is_multiple_of(3) {
            text.push(',');
        }
        text.push(digit);
    }

    text
}

pub fn persian(text: &str) -> String {
    text.chars()
        .map(|letter| match letter {
            '0'..='9' => char::from_u32(letter as u32 - '0' as u32 + '۰' as u32).unwrap_or(letter),
            ',' => '٬',
            _ => letter,
        })
        .collect()
}
