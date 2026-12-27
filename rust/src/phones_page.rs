use laravel::http::middleware::Throttle;
use laravel::prelude::*;
use laravel::view::Html;
use serde_json::json;

use crate::config::settings;
use crate::pay_page::{persian, private};
use crate::{NAME, connected, now, pair, phones, revoke};

/// Adds the page where a manager connects phones and cuts them off. Call it in the application's web routes, with its own
/// path and middleware:
///
/// ```
/// use laravel::auth::Authenticate;
/// use laravel::prelude::*;
///
/// pub fn routes(route: &mut Router) {
///     route.prefix("/admin/phones").middleware(Authenticate).group(laravel_card_to_card::phones_page);
/// }
/// ```
///
/// Everyone who can open it can confirm payments, so add a middleware that lets only managers in: `Authenticate` alone isn't
/// enough on a site whose customers sign in.
pub fn phones_page(route: &mut Router) {
    route.get("/", index);
    route
        .post("/", store)
        .middleware(Throttle::per_minute(10).bucket("card-to-card-pair"));
    route.get("/{phone}", show);
    route.delete("/{phone}", destroy);
}

/// A second guard, for a site that forgot its own middleware. It can't know which users are managers.
pub async fn signed_in(request: &Request) -> laravel::Result<()> {
    laravel::abort_unless(request.authenticated().await?, 403)
}

pub fn unstored(data: impl serde::Serialize) -> Response {
    Json(data).with_header("cache-control", "no-store").into_response()
}

async fn index(request: Request) -> laravel::Result<Response> {
    signed_in(&request).await?;
    let phones: Vec<_> = phones()
        .await?
        .into_iter()
        .map(|phone| {
            let at = phone.last_seen_at.as_second();
            json!({
                "id": phone.id,
                "name": phone.name,
                "last_seen_at": at,
                "online": phone.online,
                "ago": ago(now() - at),
            })
        })
        .collect();
    if request.wants_json() {
        return Ok(unstored(json!({ "phones": phones })));
    }
    let settings = settings().await?;
    let config = &settings.0;
    let page = view(
        format!("{NAME}::phones"),
        data! {
            shop => config.shop,
            logo => config.logo,
            phones,
            app_url => config.app_url,
            base => request.uri().path().trim_end_matches('/'),
        },
    )
    .with_html("style", Html::raw(include_str!("../resources/phones.css")))
    .with_html("script", Html::raw(include_str!("../resources/phones.js")));

    Ok(private(page).into_response())
}

#[laravel::input]
struct NewPhone {
    name: Option<String>,
}

/// Answers with the code. Only the answer to a POST has it, so that no browser or proxy keeps it.
async fn store(request: Request) -> laravel::Result<Response> {
    signed_in(&request).await?;
    let asked: NewPhone = request.parse()?;
    let name: String = asked.name.unwrap_or_default().trim().chars().take(50).collect();
    let link = pair(if name.is_empty() { "Phone" } else { &name }).await?;

    Ok(unstored(link).with_status(201))
}

async fn show(Params(phone): Params<i64>, request: Request) -> laravel::Result<Response> {
    signed_in(&request).await?;

    Ok(unstored(json!({ "connected": connected(phone).await? })))
}

async fn destroy(Params(phone): Params<i64>, request: Request) -> laravel::Result<Response> {
    signed_in(&request).await?;

    Ok(unstored(json!({ "done": revoke(phone).await? })))
}

/// How long ago a phone spoke, in Persian.
fn ago(seconds: i64) -> String {
    let minutes = seconds.max(0) / 60;
    let (count, unit) = match minutes {
        0 => return "همین حالا".into(),
        1..60 => (minutes, "دقیقه"),
        60..1440 => (minutes / 60, "ساعت"),
        _ => (minutes / 1440, "روز"),
    };

    format!("{} {unit} پیش", persian(&count.to_string()))
}
