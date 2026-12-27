mod app;

use app::{NOON, User, begin, configure, id, noon, order, payable, site, site_with, verified};
use laravel::db;
use laravel::testing::TestResponse;
use laravel::testing::prelude::*;
use laravel_card_to_card::{
    Card, ConfirmedBy, Decision, IPhoneKey, Phone, SmsKind, change_card, confirm, connected, deposits, pair_iphone,
    phones, revoke,
};
use laravel_pardakht::Code;
use serde_json::Value;

const ADDRESS: &str = "/card-to-card/iphone";

/// Connects an iPhone whose Shortcut sends the SMS of the main card.
async fn iphone() -> IPhoneKey {
    pair_iphone(&id("main").await, "Sara's iPhone").await.unwrap().unwrap()
}

async fn send(app: &Application, body: Value) -> TestResponse {
    app.post(ADDRESS).json(body).await
}

/// Sends an SMS, and returns what it was and what became of it.
async fn says(app: &Application, iphone: &IPhoneKey, text: &str) -> (String, Option<String>) {
    let answer = send(app, json!({ "key": iphone.key, "text": text, "sender": "+98 21 000" })).await;
    answer.assert_ok();
    let answer = answer.json();

    (
        answer["sms"].as_str().unwrap().into(),
        answer["status"].as_str().map(Into::into),
    )
}

fn deposit_sms(rials: i64, balance: i64) -> String {
    format!("واریز به حساب 1234567890\nمبلغ: {rials} ریال\nمانده: {balance} ریال")
}

async fn only_phone() -> Phone {
    let [phone]: [Phone; 1] = phones().await.unwrap().try_into().unwrap();

    phone
}

/// Go and PHP read the same messages.
#[tokio::test]
async fn reads_the_messages_of_banks() {
    let cases: Vec<Value> = serde_json::from_str(include_str!("../../testdata/sms.json")).unwrap();
    for case in cases {
        let patterns: Vec<String> = serde_json::from_value(case["patterns"].clone()).unwrap();
        let app = configure(move |config| config.sms_patterns.clone_from(&patterns)).create();
        app.travel_to(noon());
        app.scope(async || read_case(&app, &case).await).await;
    }
}

async fn read_case(app: &Application, case: &Value) {
    let name = &case["name"];
    let main = id("main").await;
    let card = Card {
        id: main,
        holder: "سارا احمدی".into(),
        account: case["account"].as_str().unwrap().into(),
        ..Card::default()
    };
    change_card(card).await.unwrap().unwrap();
    let iphone = iphone().await;
    let mut ids = Vec::new();
    for message in case["messages"].as_array().unwrap() {
        app.travel(message["after"].as_i64().unwrap_or(1).seconds());
        let text = message["text"].as_str().unwrap();
        let sms = says(app, &iphone, text).await.0;
        assert_eq!(sms, message["sms"], "{name}: {text}");
        if sms != "repeated" {
            assert_eq!(json!(only_phone().await.last_sms), message["sms"], "{name}");
        }
        if sms != "deposit" {
            ids.push(0);
            continue;
        }
        let got = deposits(None).await.unwrap().remove(0);
        ids.push(got.id);
        let read = json!([got.amount, got.balance_follows, got.payer_card, got.payer_name]);
        let wanted = ["amount", "follows", "payer_card", "payer_name"].map(|field| &message[field]);
        assert_eq!(read, json!(wanted), "{name}: {text}");
        assert_eq!(got.received_at, laravel::now().timestamp(), "{name}");
        if let Some(place) = message["confirm"].as_u64() {
            let decision = Decision {
                payment_id: Some(begin(250_000).await.id),
                ..Decision::default()
            };
            assert!(confirm(ids[usize::try_from(place).unwrap()], decision).await.unwrap());
        }
    }
}

#[laravel::test(app = site)]
async fn an_iphone_confirms_a_payment(app: Application) -> laravel::Result<()> {
    let iphone = iphone().await;
    assert_eq!(iphone.address, "http://localhost/card-to-card/iphone");
    assert!(!connected(iphone.phone).await?);
    assert_eq!(
        order(250_000, "early").await.unwrap_err().code,
        Code::GatewayUnreachable
    );

    assert_eq!(says(&app, &iphone, "").await, ("test".into(), None));
    assert!(connected(iphone.phone).await?);
    let payment = begin(250_000).await;
    let text = deposit_sms(payable(&payment), 9_000_000);
    assert_eq!(
        says(&app, &iphone, &text).await,
        ("deposit".into(), Some("matched".into()))
    );
    assert_eq!(verified(&payment).await, None);

    // The next one is forged: who wrote it doesn't know the balance.
    let forged = begin(250_000).await;
    let text = deposit_sms(payable(&forged), 9_999_999);
    assert_eq!(says(&app, &iphone, &text).await.1.as_deref(), Some("review"));
    assert_eq!(verified(&forged).await, Some(Code::InProgress));
    let genuine = begin(300_000).await;
    let text = deposit_sms(payable(&genuine), 9_000_000 + payable(&genuine));
    assert_eq!(says(&app, &iphone, &text).await.1.as_deref(), Some("matched"));
    assert_eq!(verified(&genuine).await, None);

    Ok(())
}

/// The iPhone sends two messages of one moment at once, and the second one can be faster.
#[laravel::test(app = site)]
async fn messages_in_another_order_confirm_their_payments(app: Application) {
    let iphone = iphone().await;
    let status = async |text: &str| says(&app, &iphone, text).await.1.unwrap();
    status(&deposit_sms(1_000_000, 5_000_000)).await;
    let mut balance = 5_000_000;
    let (mut payments, mut texts) = (Vec::new(), Vec::new());
    for _ in 0..5 {
        let payment = begin(250_000).await;
        balance += payable(&payment);
        texts.push(deposit_sms(payable(&payment), balance));
        payments.push(payment);
    }
    for place in [3, 1, 4, 2] {
        assert_eq!(status(&texts[place]).await, "review");
    }
    assert_eq!(verified(&payments[3]).await, Some(Code::InProgress));
    assert_eq!(status(&texts[0]).await, "matched");
    for payment in &payments {
        assert_eq!(verified(payment).await, None);
    }
    let next = begin(250_000).await;
    balance += payable(&next);
    assert_eq!(status(&deposit_sms(payable(&next), balance)).await, "matched");

    // Too late, only a person knows.
    let (late, early) = (begin(300_000).await, begin(300_000).await);
    let both = balance + payable(&late) + payable(&early);
    assert_eq!(status(&deposit_sms(payable(&early), both)).await, "review");
    app.travel(11.minutes());
    assert_eq!(
        status(&deposit_sms(payable(&late), balance + payable(&late))).await,
        "matched"
    );
    assert_eq!(verified(&early).await, Some(Code::InProgress));
}

/// An iPhone is silent while no SMS comes, which says nothing about it.
#[laravel::test(app = site)]
async fn a_silent_iphone_is_online(app: Application) {
    let iphone = iphone().await;
    says(&app, &iphone, "").await;
    app.travel(48.hours());
    let payment = begin(250_000).await;
    let phone = only_phone().await;
    assert!(phone.online && phone.iphone);
    assert_eq!(phone.last_sms, Some(SmsKind::Test));
    assert_eq!(json!(phone)["last_sms"], "test");
    app.travel(16.minutes());
    assert_eq!(verified(&payment).await, Some(Code::NotPaid)); // it sends nothing later
}

#[laravel::test(app = site)]
async fn an_iphone_needs_its_key(app: Application) -> laravel::Result<()> {
    let first = iphone().await;
    let hash: Option<String> = db::table("card_to_card_devices").value("key_hash").await?;
    let hash = hash.unwrap();
    assert_eq!(hash.len(), 64);
    for body in [
        json!({}),
        json!({ "key": null, "text": "x" }),
        json!({ "key": hash }),
        json!({ "key": [1] }),
    ] {
        send(&app, body).await.assert_unauthorized();
    }
    app.post(ADDRESS).body("{").await.assert_unprocessable();
    // The Shortcut may send something else in place of a text.
    send(&app, json!({ "key": first.key, "text": null, "sender": { "a": 1 } }))
        .await
        .assert_ok();

    assert!(revoke(first.phone).await?);
    send(&app, json!({ "key": first.key, "text": deposit_sms(10_000, 20_000) }))
        .await
        .assert_unauthorized();

    let late = iphone().await;
    app.travel(25.hours());
    send(&app, json!({ "key": late.key })).await.assert_unauthorized();

    Ok(())
}

fn decides() -> Application {
    site_with(|config| config.confirm = ConfirmedBy::Application)
}

#[laravel::test(app = decides)]
async fn the_application_decides_about_the_deposit_of_an_iphone(app: Application) {
    let iphone = iphone().await;
    says(&app, &iphone, "").await;
    let payment = begin(250_000).await;
    let text = deposit_sms(payable(&payment), 9_000_000);
    assert_eq!(says(&app, &iphone, &text).await.1.as_deref(), Some("review"));
    assert_eq!(verified(&payment).await, Some(Code::InProgress));
}

#[laravel::test(app = site)]
async fn the_manager_connects_an_iphone(app: Application) {
    let main = id("main").await;
    app.post("/admin/iphones")
        .json(json!({ "card": main }))
        .await
        .assert_forbidden();
    let post = async |body: Value| app.post("/admin/iphones").acting_as(&User).json(body).await;
    let get = async |path: &str| app.get(path).acting_as(&User).await;
    post(json!({ "card": "0" }))
        .await
        .assert_unprocessable()
        .assert_json_path("field", "card");
    let key = post(json!({ "card": main, "name": " Sara " })).await;
    key.assert_status(201).assert_header("cache-control", "no-store");
    let key = key.json();
    let one = format!("/admin/phones/{}", key["phone"]);
    assert_eq!(key["expires_at"], NOON + 86400);
    get(&one).await.assert_json_path("connected", false);
    get("/admin/phones").await.assert_exact_json(json!({ "phones": [] }));
    send(&app, json!({ "key": key["key"] })).await.assert_ok();
    get(&one).await.assert_json_path("connected", true);
    get("/admin/phones")
        .await
        .assert_json_path("phones.0.name", "Sara")
        .assert_json_path("phones.0.iphone", true);

    app.command(&format!("card-to-card:pair --iphone={main}"))
        .await
        .assert_successful()
        .assert_output_contains("/card-to-card/iphone");
    app.command("card-to-card:pair --iphone=0").await.assert_failed();
}
