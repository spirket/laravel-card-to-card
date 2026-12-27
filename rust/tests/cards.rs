mod app;

use std::sync::Arc;

use app::*;
use laravel::testing::prelude::*;
use laravel::time::ToSpan;
use laravel_card_to_card::{Card, CardError, add_card, ready, remove_card};
use serde_json::Value;

const PASARGAD: &str = "5022291234567897";
const SHEBA: &str = "IR110620000000123456789012";

fn written(number: &str, holder: &str) -> Card {
    Card {
        number: number.into(),
        holder: holder.into(),
        ..Card::default()
    }
}

async fn add(number: &str, holder: &str) -> String {
    add_card(written(number, holder)).await.unwrap().unwrap().id
}

/// The cards of the newest payment.
async fn shown(phone: &TestPhone) -> Value {
    phone.inbox().await["waiting"][0]["cards"].clone()
}

fn without_cards() -> Application {
    site_with(|config| config.cards.clear())
}

#[laravel::test(app = without_cards)]
async fn customers_see_a_card_of_the_manager_when_a_phone_has_its_sms(app: Application) {
    let app = Arc::new(app);
    let id = add("۵۰۲۲ ۲۹۱۲ ۳۴۵۶ ۷۸۹۷", " سارا احمدی ").await;
    let phone = phone(&app, &[]).await;
    assert!(!ready().await.unwrap());
    phone
        .ask("sync", json!({ "cards": [id] }))
        .await
        .assert_json_path("cards.0.id", &id)
        .assert_json_path("cards.0.number", "5022 **** **** 7897");

    let payment = begin(250_000).await;
    app.get(page(&payment))
        .await
        .assert_see_html(&format!(r#"data-copy="{PASARGAD}""#));
    assert_eq!(phone.deposit(payable(&payment), json!({ "card": id })).await, "matched");
}

#[laravel::test(app = site)]
async fn a_removed_card_stops_no_other_card_and_loses_no_deposit(app: Application) {
    let app = Arc::new(app);
    let id = add(PASARGAD, "سارا").await;
    let phone = phone(&app, &["main", &id]).await;
    let payment = begin(250_000).await;
    assert!(remove_card(&id).await.unwrap());
    assert!(!remove_card(&id).await.unwrap());

    let answer = phone.ask("sync", json!({ "cards": ["main", id, "gone"] })).await;
    answer.assert_ok();
    assert_eq!(answer.json()["cards"].as_array().unwrap().len(), 2);
    app.travel_to(noon() + 1.second());
    begin(250_000).await;
    assert_eq!(shown(&phone).await, json!(["main"]));
    assert_eq!(phone.deposit(payable(&payment), json!({ "card": id })).await, "matched");

    // The phone still has its SMS, so it is back at once.
    assert_eq!(add(PASARGAD, "مریم").await, id);
    app.travel_to(noon() + 2.seconds());
    begin(250_000).await;
    assert_eq!(shown(&phone).await, json!(["main", id]));
}

#[laravel::test(app = site)]
async fn a_card_is_added_once(_app: Application) {
    add(PASARGAD, "سارا").await;
    for number in [PASARGAD, "6037991234567893"] {
        assert_eq!(add_card(written(number, "سارا")).await.unwrap(), Err(CardError::Taken));
    }
}

#[laravel::test(app = site)]
async fn the_manager_adds_changes_and_removes_a_card(app: Application) {
    app.get("/admin/cards").await.assert_forbidden();
    app.post("/admin/cards").json(json!({})).await.assert_forbidden();
    app.put("/admin/cards/panel-1").json(json!({})).await.assert_forbidden();
    app.delete("/admin/cards/panel-1").await.assert_forbidden();
    app.assert_database_empty("card_to_card_cards").await;

    let app = Arc::new(app);
    let user = User;
    let list = async || {
        app.get("/admin/cards")
            .acting_as(&user)
            .header("accept", "application/json")
            .await
    };
    let put = async |id: &str, body: Value| app.put(format!("/admin/cards/{id}")).acting_as(&user).json(body).await;
    let delete = async |id: &str| app.delete(format!("/admin/cards/{id}")).acting_as(&user).await;

    let added = app
        .post("/admin/cards")
        .acting_as(&user)
        .json(json!({ "number": PASARGAD, "holder": "سارا </script>", "sheba": &SHEBA[2..] }))
        .await;
    added
        .assert_created()
        .assert_json_path("sheba", SHEBA)
        .assert_json_path("changeable", true)
        .assert_json_path("phone", "none");
    let id = added.json()["id"].as_str().unwrap().to_owned();
    app.get("/admin/cards")
        .acting_as(&user)
        .await
        .assert_ok()
        .assert_see("۵۰۲۲ ۲۹۱۲ ۳۴۵۶ ۷۸۹۷")
        .assert_see("از تنظیمات سایت")
        .assert_dont_see_html("سارا </script>")
        .assert_header("x-frame-options", "DENY");

    phone(&app, &["main", &id]).await;
    put(
        &id,
        json!({ "number": "6037991234567893", "holder": "مریم", "bank": null }),
    )
    .await
    .assert_exact_json(json!({ "done": true }));
    list()
        .await
        .assert_json_path("cards.2.holder", "مریم")
        .assert_json_path("cards.2.number", PASARGAD)
        .assert_json_path("cards.2.sheba", "")
        .assert_json_path("cards.2.phone", "online")
        .assert_json_path("cards.0.changeable", false)
        .assert_json_path("cards.1.phone", "none");
    app.travel_to(noon() + 61.minutes());
    list().await.assert_json_path("cards.2.phone", "away");

    delete(&id).await.assert_exact_json(json!({ "done": true }));
    for other in [id.as_str(), "main", "panel-x"] {
        delete(other).await.assert_exact_json(json!({ "done": false }));
        put(other, json!({ "holder": "x" }))
            .await
            .assert_exact_json(json!({ "done": false }));
    }
    assert_eq!(list().await.json()["cards"].as_array().unwrap().len(), 2);
}

#[laravel::test(app = site)]
async fn the_page_says_which_field_is_wrong(app: Application) {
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
            .assert_exact_json(json!({ "field": field, "taken": taken }));
    }
    app.assert_database_empty("card_to_card_cards").await;
}
