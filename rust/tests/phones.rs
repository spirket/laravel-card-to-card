mod app;

use std::sync::Arc;

use app::{
    NOON, TestPhone, User, begin, deposit, new_key, page, pair_with, payable, phone, sha256, site, site_with, status,
};
use base64::prelude::{BASE64_STANDARD, Engine};
use laravel::testing::prelude::*;
use laravel_card_to_card::{CardToCard, CardToCardServiceProvider, connected, pair, ready};
use laravel_pardakht::PardakhtServiceProvider;
use p384::elliptic_curve::Generate;
use p384::pkcs8::EncodePublicKey;

#[laravel::test(app = site)]
async fn a_code_pairs_one_phone(app: Application) -> laravel::Result<()> {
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
        let mut wrong = deposit(1000);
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
async fn the_page_of_the_phones_is_for_a_signed_in_user(app: Application) {
    app.get("/admin/phones").await.assert_forbidden();
    app.post("/admin/phones").json(json!({})).await.assert_forbidden();
    app.delete("/admin/phones/1").await.assert_forbidden();
    app.assert_database_empty("card_to_card_devices").await;

    let user = User;
    let get = async |path: &str| app.get(path).acting_as(&user).await;
    let json = async |path: &str| {
        app.get(path)
            .acting_as(&user)
            .header("accept", "application/json")
            .await
    };
    get("/admin/phones")
        .await
        .assert_ok()
        .assert_see("هنوز گوشی‌ای وصل نیست")
        .assert_header("x-frame-options", "DENY")
        .assert_see_html("/admin/phones");
    let link = app
        .post("/admin/phones")
        .acting_as(&user)
        .json(json!({ "name": "<b>گوشی</b>" }))
        .await;
    link.assert_created().assert_header("cache-control", "no-store");
    let link = link.json();
    let one = format!("/admin/phones/{}", link["phone"]);
    json(&one).await.assert_exact_json(json!({ "connected": false }));
    pair_with(&app, link["code"].as_str().unwrap(), &new_key().1)
        .await
        .assert_ok();
    json(&one).await.assert_exact_json(json!({ "connected": true }));
    get("/admin/phones")
        .await
        .assert_see("<b>گوشی</b>")
        .assert_dont_see_html("<b>گوشی</b></b>")
        .assert_dont_see(link["code"].as_str().unwrap());
    json("/admin/phones").await.assert_json_path("phones.0.online", true);
    app.delete(&one)
        .acting_as(&user)
        .await
        .assert_exact_json(json!({ "done": true }));
    json("/admin/phones").await.assert_exact_json(json!({ "phones": [] }));
}

fn with_a_logo() -> Application {
    site_with(|config| config.logo = "https://shop.test/logo.png".into())
}

#[laravel::test(app = with_a_logo)]
async fn the_page_shows_the_card_and_follows_the_payment(app: Application) {
    let app = Arc::new(app);
    let phone = phone(&app, &["main"]).await;
    let payment = begin(250_000).await;
    let page = page(&payment);
    app.get(&page)
        .await
        .assert_ok()
        .assert_see("۶۰۳۷ ۹۹۱۲ ۳۴۵۶ ۷۸۹۳")
        .assert_see_html(&format!(r#"data-copy="{}""#, payment.meta("payable")))
        .assert_see(&format!(
            "https://shop.test/callback?order=7&card-to-card={}",
            payment.token
        ))
        .assert_see("https://shop.test/logo.png")
        .assert_see_html("/card-to-card/fonts/vazirmatn.woff2")
        .assert_header("x-frame-options", "DENY");
    let state = format!("{page}/status");
    app.get(&state)
        .await
        .assert_exact_json(json!({ "paid": false, "claimed": false, "seconds_left": 600 }));
    app.post(format!("{page}/claim"))
        .await
        .assert_json_path("claimed", true);
    assert_eq!(phone.inbox().await["waiting"][0]["claimed"], true);
    phone.deposit(payable(&payment), json!({})).await;
    app.get(&state).await.assert_json_path("paid", true);
    app.get("/card-to-card/pay/nobody").await.assert_not_found();
    app.get("/card-to-card/fonts/lalezar.woff2")
        .await
        .assert_ok()
        .assert_header("content-type", "font/woff2");
    app.get("/card-to-card/fonts/other.woff2").await.assert_not_found();
    app.get("/card-to-card")
        .await
        .assert_exact_json(json!({ "card-to-card": 1 }));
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

#[tokio::test]
async fn the_settings_are_checked() {
    for (wrong, name, value) in [
        ("", "CARD_TO_CARD_SHOP", "Shop"),
        ("is wrong", "CARD_TO_CARD_CARD", "6037991234567890"),
        ("has no holder", "CARD_TO_CARD_HOLDER", " "),
        ("reserve_for", "CARD_TO_CARD_RESERVE_MINUTES", "5"),
        ("max_extra", "CARD_TO_CARD_MAX_EXTRA", "0"),
        ("set CARD_TO_CARD", "CARD_TO_CARD_CARD", ""),
    ] {
        let result = Application::configure()
            .for_testing(env!("CARGO_MANIFEST_DIR"))
            .with_envs([
                ("DATABASE_URL", "sqlite::memory:"),
                ("CARD_TO_CARD_CARD", "6037-9912-3456-7893"),
                ("CARD_TO_CARD_HOLDER", "سارا احمدی"),
            ])
            .with_env(name, value)
            .with_providers(|providers| {
                providers.add(PardakhtServiceProvider::new().gateway(CardToCard));
                providers.add(CardToCardServiceProvider);
            })
            .create()
            .boot()
            .await;
        match result {
            Ok(_) => assert_eq!(wrong, ""),
            Err(error) => assert!(
                !wrong.is_empty() && format!("{error:?}").contains(wrong),
                "{wrong}: {error:?}"
            ),
        }
    }
}
