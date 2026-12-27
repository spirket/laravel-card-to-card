mod app;

use std::sync::Arc;

use app::*;
use laravel::cache;
use laravel::db::{self, values};
use laravel::testing::prelude::*;
use laravel::time::ToSpan;
use laravel_card_to_card::{Card, CardError, add_card, cards, change_card, ready, remove_card};
use serde_json::Value;

const PASARGAD: &str = "5022291234567897";
const SHEBA: &str = "IR110620000000123456789012";

async fn holders() -> Vec<String> {
    cards().await.unwrap().into_iter().map(|card| card.holder).collect()
}

/// The cards of the newest payment.
async fn shown(phone: &TestPhone) -> Value {
    phone.inbox().await["waiting"][0]["cards"].clone()
}

#[laravel::test(app = site)]
async fn customers_see_a_card_when_a_phone_has_its_sms(app: Application) {
    let app = Arc::new(app);
    app::id("main").await;
    let id = add("۵۰۲۲ ۲۹۱۲ ۳۴۵۶ ۷۸۹۷", " سارا احمدی ").await;
    let phone = phone(&app, &[]).await;
    assert!(!ready().await.unwrap());
    phone
        .ask("sync", json!({ "cards": [id] }))
        .await
        .assert_json_path("cards.2.id", &id)
        .assert_json_path("cards.2.number", "5022 **** **** 7897");

    let payment = begin(250_000).await;
    show(&app, &payment)
        .await
        .assert_json_path("cards.0.number", PASARGAD)
        .assert_json_missing_path("cards.1");
    assert_eq!(phone.deposit(payable(&payment), json!({ "card": id })).await, "matched");
}

#[laravel::test(app = site)]
async fn a_removed_card_stops_no_other_card_and_loses_no_deposit(app: Application) {
    let app = Arc::new(app);
    let main = app::id("main").await;
    let id = add(PASARGAD, "سارا").await;
    let phone = phone(&app, &["main", &id]).await;
    let payment = begin(250_000).await;
    assert!(remove_card(&id).await.unwrap());
    assert!(!remove_card(&id).await.unwrap());

    let answer = phone.ask("sync", json!({ "cards": [main, id, "gone"] })).await;
    answer.assert_ok();
    assert_eq!(answer.json()["cards"].as_array().unwrap().len(), 2);
    app.travel_to(noon() + 1.second());
    begin(250_000).await;
    assert_eq!(shown(&phone).await, json!([main]));
    assert_eq!(phone.deposit(payable(&payment), json!({ "card": id })).await, "matched");

    // The phone still has its SMS, so it is back at once.
    assert_eq!(add(PASARGAD, "مریم").await, id);
    app.travel_to(noon() + 2.seconds());
    begin(250_000).await;
    assert_eq!(shown(&phone).await, json!([main, id]));
}

#[laravel::test(app = site)]
async fn a_card_is_added_once(_app: Application) {
    add(PASARGAD, "سارا").await;
    let again = Card {
        number: PASARGAD.into(),
        holder: "مریم".into(),
        ..Card::default()
    };
    assert_eq!(add_card(again).await.unwrap(), Err(CardError::Taken));
    assert_eq!(holders().await, ["سارا"]);
}

#[laravel::test(app = site)]
async fn the_cards_are_cached_until_one_changes(_app: Application) -> laravel::Result<()> {
    let id = add(PASARGAD, "سارا").await;
    assert_eq!(holders().await, ["سارا"]);
    db::table("card_to_card_cards").update(values! { holder: "x" }).await?;
    assert_eq!(holders().await, ["سارا"]);

    add("6037991234567893", "مریم").await;
    assert_eq!(holders().await, ["x", "مریم"]);
    let card = Card {
        id: id.clone(),
        holder: "y".into(),
        ..Card::default()
    };
    assert_eq!(change_card(card).await?, Ok(true));
    assert_eq!(holders().await, ["y", "مریم"]);
    assert!(remove_card(&id).await?);
    assert_eq!(holders().await, ["مریم"]);

    Ok(())
}

#[laravel::test(app = site)]
async fn the_cache_is_cleared_after_the_commit_too(_app: Application) -> laravel::Result<()> {
    db::transaction(async |_| {
        add(PASARGAD, "سارا").await;
        // What another request may do, which can't see the new card yet.
        cache::put("card-to-card.cards", &json!([]), 1.hour()).await
    })
    .await?;
    assert_eq!(holders().await, ["سارا"]);

    Ok(())
}

#[laravel::test(app = site)]
async fn the_manager_adds_changes_and_removes_a_card_with_the_api(app: Application) {
    let main = format!("/admin/cards/{}", app::id("main").await);
    app.get("/admin/cards").await.assert_forbidden();
    app.post("/admin/cards").json(json!({})).await.assert_forbidden();
    app.put(&main)
        .json(json!({ "holder": "مریم" }))
        .await
        .assert_forbidden();
    app.delete(&main).await.assert_forbidden();
    assert_eq!(holders().await, ["سارا احمدی"; 2]);

    let app = Arc::new(app);
    let user = User;
    let list = async || app.get("/admin/cards").acting_as(&user).await;
    let put = async |id: &str, body: Value| app.put(format!("/admin/cards/{id}")).acting_as(&user).json(body).await;
    let delete = async |id: &str| app.delete(format!("/admin/cards/{id}")).acting_as(&user).await;

    let added = app
        .post("/admin/cards")
        .acting_as(&user)
        .json(json!({ "number": PASARGAD, "holder": "سارا", "sheba": &SHEBA[2..] }))
        .await;
    added
        .assert_created()
        .assert_json_path("sheba", SHEBA)
        .assert_json_path("phone", "none");
    let id = added.json()["id"].as_str().unwrap().to_owned();
    phone(&app, &["main", &id]).await;
    put(
        &id,
        json!({ "number": "6037991234567893", "holder": "مریم", "bank": null }),
    )
    .await
    .assert_ok()
    .assert_json_path("number", PASARGAD)
    .assert_json_path("holder", "مریم")
    .assert_json_path("phone", "online");
    list()
        .await
        .assert_json_path("cards.2.holder", "مریم")
        .assert_json_path("cards.2.number", PASARGAD)
        .assert_json_path("cards.2.sheba", "")
        .assert_json_path("cards.2.phone", "online")
        .assert_json_path("cards.1.phone", "none");
    app.travel_to(noon() + 61.minutes());
    list().await.assert_json_path("cards.2.phone", "away");

    delete(&id).await.assert_no_content();
    for other in [id.as_str(), "main", "0", "1x"] {
        delete(other).await.assert_not_found();
        put(other, json!({ "holder": "x" })).await.assert_not_found();
    }
    assert_eq!(list().await.json()["cards"].as_array().unwrap().len(), 2);
}

#[laravel::test(app = site)]
async fn the_api_says_which_field_is_wrong(app: Application) {
    app::id("main").await;
    let long = "ب".repeat(51);
    for (field, value, taken) in [
        ("number", "5022291234567890", false),
        ("number", "", false),
        ("number", "6037-9912-3456-7893", true),
        ("holder", " ", false),
        ("bank", &long, false),
        ("account", "12-a", false),
        ("sheba", "IR120620000000123456789012", false),
    ] {
        let mut body = json!({ "number": PASARGAD, "holder": "سارا" });
        body[field] = value.into();
        app.post("/admin/cards")
            .acting_as(&User)
            .json(body)
            .await
            .assert_unprocessable()
            .assert_json_path("field", field)
            .assert_json_path("taken", taken)
            .assert_see("message");
    }
    assert_eq!(holders().await, ["سارا احمدی"; 2]);
}
