mod app;

use std::sync::Arc;

use app::{
    NOON, TestPhone, User, begin, deposit, id, new_key, pair_with, payable, phone, sha256, show, site, site_with,
    status,
};
use base64::prelude::{BASE64_STANDARD, Engine};
use laravel::testing::prelude::*;
use laravel_card_to_card::{connected, pair, ready};
use p384::elliptic_curve::Generate;
use p384::pkcs8::EncodePublicKey;

#[laravel::test(app = site)]
async fn a_code_pairs_one_phone(app: Application) -> laravel::Result<()> {
    id("main").await;
    let (_, key) = new_key();
    let link = pair("Shop phone").await?;
    assert_eq!(
        link.url(),
        format!(
            "card-to-card://pair?site=http%3A%2F%2Flocalhost%2Fcard-to-card&code={}",
            link.code
        )
    );
    let json = serde_json::to_value(&link)?;
    assert!(json["qr"].as_str().unwrap().starts_with("data:image/svg+xml;base64,"));
    assert_eq!(json["code"], link.code);
    assert!(link.qr()?.ends_with("</svg>"));
    assert!(!connected(link.phone).await?);

    pair_with(&app, &link.code.to_lowercase(), &key)
        .await
        .assert_ok()
        .assert_json_path("device", link.phone)
        .assert_json_path("cards.0.number", "6037 **** **** 7893")
        .assert_json_path("sms_patterns", json!([]));
    assert!(connected(link.phone).await?);
    pair_with(&app, &link.code, &key).await.assert_unprocessable();
    app.assert_database_has("card_to_card_devices", json!({ "id": link.phone, "code_hash": null }))
        .await;

    Ok(())
}

#[laravel::test(app = site)]
async fn a_code_ends_after_ten_minutes(app: Application) -> laravel::Result<()> {
    let code = pair("test").await?.code;
    app.travel(11.minutes());
    pair_with(&app, &code, &new_key().1).await.assert_unprocessable();

    Ok(())
}

#[laravel::test(app = site)]
async fn only_a_p256_key_pairs(app: Application) -> laravel::Result<()> {
    let other = p384::ecdsa::SigningKey::generate();
    let other = BASE64_STANDARD.encode(other.verifying_key().to_public_key_der()?.as_bytes());
    let code = pair("test").await?.code;
    for wrong in ["", "nonsense", &other] {
        pair_with(&app, &code, wrong).await.assert_unprocessable();
    }
    pair_with(&app, &code, &new_key().1).await.assert_ok();

    Ok(())
}

#[laravel::test(app = site)]
async fn guessing_codes_is_slowed_down(app: Application) {
    let (_, key) = new_key();
    for _ in 0..10 {
        pair_with(&app, "WRONG", &key).await.assert_unprocessable();
    }
    pair_with(&app, "WRONG", &key).await.assert_too_many_requests();
}

#[laravel::test(app = site)]
async fn a_request_needs_the_phones_own_signature(app: Application) {
    let app = Arc::new(app);
    let phone = phone(&app, &["main"]).await;
    let with_another_key = TestPhone {
        key: new_key().0,
        ..phone.clone()
    };
    with_another_key.ask("inbox", json!({})).await.assert_unauthorized();
    let another = TestPhone {
        id: phone.id + 1,
        ..phone.clone()
    };
    another.ask("inbox", json!({})).await.assert_unauthorized();
    // A signature of one action is not good for another.
    phone
        .ask_as("inbox", "sync", json!({}), NOON)
        .await
        .assert_unauthorized();
    app.post("/card-to-card/app/inbox")
        .json(json!({}))
        .await
        .assert_unauthorized();
    app.post("/card-to-card/app/other")
        .json(json!({}))
        .await
        .assert_not_found();
    phone.ask("inbox", json!({})).await.assert_ok();
    phone
        .ask_as("inbox", "inbox", json!({}), NOON - 301)
        .await
        .assert_status(409)
        .assert_exact_json(json!({ "error": "clock", "time": NOON }));
}

#[laravel::test(app = site)]
async fn a_phone_that_is_cut_off_can_do_nothing(app: Application) -> laravel::Result<()> {
    let app = Arc::new(app);
    let phone = phone(&app, &["main"]).await;
    app.command("card-to-card:phones")
        .await
        .assert_successful()
        .assert_output_contains("test");
    app.command("card-to-card:phones --revoke=1000").await.assert_failed();
    assert!(phone.done("leave", json!({})).await);
    phone.ask("inbox", json!({})).await.assert_unauthorized();
    assert!(!ready().await?);

    Ok(())
}

#[laravel::test(app = site)]
async fn a_wrong_deposit_is_refused(app: Application) {
    let app = Arc::new(app);
    let phone = phone(&app, &["main"]).await;
    for (field, value) in [
        ("amount", json!(0)),
        ("amount", json!("many")),
        ("card", json!("other")),
        ("sms_id", json!("x")),
        ("sender", json!("")),
        ("received_at", json!(NOON + 86400)),
    ] {
        let mut wrong = deposit(1000).await;
        wrong[field] = value;
        phone
            .ask("deposits", json!({ "deposits": [wrong] }))
            .await
            .assert_unprocessable();
    }
    app.assert_database_empty("card_to_card_deposits").await;
}

#[laravel::test(app = site)]
async fn the_pair_command_shows_the_address_and_the_code(app: Application) {
    app.command("card-to-card:pair 'Shop phone'")
        .await
        .assert_successful()
        .assert_output_contains("http://localhost/card-to-card")
        .assert_output_contains("█");
    app.assert_database_has("card_to_card_devices", json!({ "name": "Shop phone" }))
        .await;
}

#[laravel::test(app = site)]
async fn the_manager_connects_and_cuts_off_a_phone_with_the_api(app: Application) {
    app.get("/admin/phones").await.assert_forbidden();
    app.post("/admin/phones").json(json!({})).await.assert_forbidden();
    app.get("/admin/phones/1").await.assert_forbidden();
    app.delete("/admin/phones/1").await.assert_forbidden();
    app.assert_database_empty("card_to_card_devices").await;

    let get = async |path: &str| app.get(path).acting_as(&User).await;
    get("/admin/phones").await.assert_exact_json(json!({ "phones": [] }));
    let link = app
        .post("/admin/phones")
        .acting_as(&User)
        .json(json!({ "name": " گوشی " }))
        .await;
    link.assert_created().assert_header("cache-control", "no-store");
    let link = link.json();
    let one = format!("/admin/phones/{}", link["phone"]);
    get(&one).await.assert_exact_json(json!({ "connected": false }));
    pair_with(&app, link["code"].as_str().unwrap(), &new_key().1)
        .await
        .assert_ok();
    get(&one).await.assert_exact_json(json!({ "connected": true }));
    get("/admin/phones").await.assert_exact_json(json!({
        "phones": [{ "id": link["phone"], "name": "گوشی", "cards": [], "last_seen_at": NOON, "online": true, "iphone": false, "last_sms": null }],
    }));
    app.delete(&one).acting_as(&User).await.assert_no_content();
    app.delete(&one).acting_as(&User).await.assert_not_found();
    get("/admin/phones").await.assert_exact_json(json!({ "phones": [] }));
}

fn with_a_logo() -> Application {
    site_with(|config| {
        config.shop = "فروشگاه".into();
        config.logo = "https://shop.test/logo.png".into();
    })
}

#[laravel::test(app = with_a_logo)]
async fn the_customers_page_has_all_that_it_needs_as_json(app: Application) {
    let app = Arc::new(app);
    let phone = phone(&app, &["main"]).await;
    let payment = begin(250_000).await;
    assert_eq!(payment.redirect_url, "");
    show(&app, &payment)
        .await
        .assert_ok()
        .assert_header("cache-control", "no-store")
        .assert_exact_json(json!({
            "token": payment.token, "status": "pending", "amount": 2_500_000, "payable": payable(&payment),
            "cards": [{
                "id": id("main").await, "number": "6037991234567893", "holder": "سارا احمدی",
                "bank": "", "account": "", "sheba": "",
            }],
            "started_at": NOON, "expires_at": NOON + 600, "seconds_left": 600, "claimed": false,
            "back_url": format!("https://shop.test/callback?order=7&card-to-card={}", payment.token),
            "shop": "فروشگاه", "logo": "https://shop.test/logo.png",
        }));
    app.post(format!("/payments/{}/claim", payment.token))
        .await
        .assert_json_path("claimed", true);
    assert_eq!(phone.inbox().await["waiting"][0]["claimed"], true);
    phone.deposit(payable(&payment), json!({})).await;
    show(&app, &payment).await.assert_json_path("status", "paid");
    app.get("/payments/nobody").await.assert_not_found();
    app.post("/payments/nobody/claim").await.assert_not_found();
    app.get("/card-to-card")
        .await
        .assert_exact_json(json!({ "card-to-card": 1 }));

    let other = begin(250_000).await;
    phone
        .deposit(payable(&other), json!({ "balance_follows": false }))
        .await;
    show(&app, &other).await.assert_json_path("status", "review");
    let late = begin(250_000).await;
    app.travel(10.minutes());
    show(&app, &late)
        .await
        .assert_json_path("status", "expired")
        .assert_json_path("seconds_left", 0);
}

#[laravel::test(app = site)]
async fn automatic_confirmation_can_be_turned_off_in_the_app(app: Application) {
    let phone = phone(&Arc::new(app), &["main"]).await;
    phone
        .ask("automatic", json!({ "on": "false" }))
        .await
        .assert_unprocessable();
    phone
        .ask("automatic", json!({ "on": false }))
        .await
        .assert_ok()
        .assert_json_path("automatic", false);
    assert_eq!(phone.deposit(payable(&begin(250_000).await), json!({})).await, "review");
    let list = phone.inbox().await;
    assert_eq!(list["deposits"][0]["payment"], list["waiting"][0]["id"]);
    let ids = json!({ "payment": list["waiting"][0]["id"], "deposit": list["deposits"][0]["id"] });
    assert!(phone.done("confirm", ids).await);
    phone
        .ask("automatic", json!({ "on": true }))
        .await
        .assert_json_path("automatic", true);
    assert_eq!(
        phone.deposit(payable(&begin(250_000).await), json!({})).await,
        "matched"
    );
}

#[laravel::test(app = site)]
async fn a_held_deposit_pays_only_after_the_app_says_that_it_is_for_this_shop(app: Application) {
    let phone = phone(&Arc::new(app), &["main"]).await;
    let (ours, theirs) = (begin(250_000).await, begin(250_000).await);
    let hold = |name: &str| json!({ "sms_id": sha256(name), "hold": true });
    assert_eq!(phone.deposit(payable(&ours), hold("a")).await, "held");
    assert_eq!(phone.deposit(payable(&ours), hold("a")).await, "held");
    assert_eq!(phone.deposit(payable(&theirs), hold("b")).await, "held");
    assert_eq!(phone.deposit(1230, hold("c")).await, "unmatched");
    assert_eq!(status(&ours).await, "pending");

    let settle = async |name: &str, ours: bool| {
        phone
            .done("settle", json!({ "sms_id": sha256(name), "ours": ours }))
            .await
    };
    assert!(settle("a", true).await);
    assert!(!settle("a", true).await);
    assert!(settle("b", false).await);
    assert!(!settle("c", true).await);
    assert_eq!(status(&ours).await, "paid");
    assert_eq!(status(&theirs).await, "pending");
    assert_eq!(phone.inbox().await["deposits"].as_array().unwrap().len(), 1);
}
