//! With `confirm` as `Application`, the phone reports and the application decides.

mod app;

use std::sync::Arc;

use app::{NOON, User, begin, id, order, payable, phone, sha256, show, site_with, status, verified};
use laravel::event;
use laravel::testing::prelude::*;
use laravel_card_to_card::{
    ConfirmedBy, Decision, DepositMatched, DepositStatus, PaymentConfirmed, confirm, confirm_payment, deposits, reject,
    waiting,
};
use laravel_pardakht::{Code, Money};

fn decides() -> Application {
    site_with(|config| config.confirm = ConfirmedBy::Application)
}

fn decides_with_a_limit() -> Application {
    site_with(|config| {
        config.confirm = ConfirmedBy::Application;
        config.review_above = Some(Money::toman(1000));
    })
}

fn by(who: &str) -> Decision {
    Decision {
        by: Some(who.into()),
        ..Decision::default()
    }
}

fn of(payment: &str) -> Decision {
    Decision {
        payment_id: Some(payment.into()),
        ..Decision::default()
    }
}

/// The id of the newest open deposit.
async fn newest() -> i64 {
    deposits(None).await.unwrap()[0].id
}

#[laravel::test(app = decides)]
async fn a_deposit_pays_nothing_until_the_application_confirms_it(app: Application) -> laravel::Result<()> {
    let app = Arc::new(app);
    let events = event::fake().only::<DepositMatched>().only::<PaymentConfirmed>();
    let phone = phone(&app, &["main"]).await;
    let payment = order(250_000, "order-1").await?;
    let payer = json!({ "payer_card": "1234", "payer_name": "مریم رضایی" });
    assert_eq!(phone.deposit(payable(&payment), payer).await, "review");

    let deposit = deposits(None).await?.remove(0);
    let expected = json!({
        "id": deposit.id, "status": "review", "card": id("main").await, "sender": "+989830009417",
        "amount": payable(&payment), "received_at": NOON, "payer_card": "1234", "payer_name": "مریم رضایی",
        "balance_follows": true, "payment": "order-1", "decided_by": null, "decided_at": null, "reason": null,
    });
    events.assert_dispatched_where::<DepositMatched>(|event| {
        event.payment_id == "order-1"
            && event.gateway == "card-to-card"
            && serde_json::to_value(&event.deposit).unwrap() == expected
    });
    events.assert_not_dispatched::<PaymentConfirmed>();
    assert_eq!(verified(&payment).await, Some(Code::InProgress));

    assert!(confirm(deposit.id, by("admin:7")).await?);
    assert!(!confirm(deposit.id, by("admin:8")).await?);
    assert!(!reject(deposit.id, by("admin:8")).await?);
    assert_eq!(verified(&payment).await, None);
    let paid = deposits(Some(DepositStatus::Matched)).await?.remove(0);
    assert_eq!(paid.decided_by.as_deref(), Some("admin:7"));
    assert_eq!(paid.decided_at.unwrap().as_second(), NOON);
    events.assert_dispatched_where::<PaymentConfirmed>(|event| {
        event.payment_id == "order-1"
            && event.by_hand
            && event.by.as_deref() == Some("admin:7")
            && event.deposit.as_ref() == Some(&paid)
    });
    app.assert_database_has(
        "card_to_card_payments",
        json!({ "token": payment.token, "decided_by": "admin:7" }),
    )
    .await;

    Ok(())
}

#[laravel::test(app = decides)]
async fn what_the_sms_does_not_have_is_null(app: Application) -> laravel::Result<()> {
    let phone = phone(&Arc::new(app), &["main"]).await;
    let rials = payable(&begin(250_000).await);
    assert_eq!(phone.deposit(rials, json!({ "balance_follows": null })).await, "review");
    let deposit = serde_json::to_value(&deposits(None).await?[0])?;
    for field in ["payer_card", "payer_name", "balance_follows"] {
        assert!(deposit.as_object().unwrap()[field].is_null(), "{field}");
    }

    let nothing = json!({ "payer_card": null, "payer_name": null });
    assert_eq!(phone.deposit(1230, nothing).await, "unmatched");
    for (field, value) in [
        ("payer_card", "12".to_owned()),
        ("payer_card", "6037991234567893".into()),
        ("payer_name", "م".repeat(101)),
    ] {
        let mut wrong = app::deposit(1000).await;
        wrong[field] = value.into();
        phone
            .ask("deposits", json!({ "deposits": [wrong] }))
            .await
            .assert_unprocessable();
    }

    Ok(())
}

#[laravel::test(app = decides_with_a_limit)]
async fn the_application_decides_about_a_suspicious_deposit_too(app: Application) {
    let events = event::fake().only::<DepositMatched>();
    let phone = phone(&Arc::new(app), &["main"]).await;
    let rials = payable(&begin(250_000).await);
    let forged = json!({ "balance_follows": false });
    assert_eq!(phone.deposit(rials, forged).await, "review");
    events.assert_dispatched_where::<DepositMatched>(|event| event.deposit.balance_follows == Some(false));
}

#[laravel::test(app = decides)]
async fn a_rejected_deposit_leaves_the_payment_open_for_its_own(app: Application) -> laravel::Result<()> {
    let app = Arc::new(app);
    let phone = phone(&app, &["main"]).await;
    let payment = begin(250_000).await;
    phone.deposit(payable(&payment), json!({})).await;
    let id = newest().await;
    let decision = Decision {
        reason: Some("از حساب دیگری است".into()),
        ..by("admin:7")
    };
    assert!(reject(id, decision).await?);
    assert!(!confirm(id, Decision::default()).await?);
    assert!(deposits(None).await?.is_empty());
    let rejected = deposits(Some(DepositStatus::Rejected)).await?.remove(0);
    assert_eq!(
        (rejected.decided_by.as_deref(), rejected.reason.as_deref()),
        (Some("admin:7"), Some("از حساب دیگری است"))
    );
    show(&app, &payment).await.assert_json_path("status", "pending");

    assert_eq!(phone.deposit(payable(&payment), json!({})).await, "review");
    assert!(confirm(newest().await, Decision::default()).await?);
    assert_eq!(verified(&payment).await, None);

    Ok(())
}

#[laravel::test(app = decides)]
async fn the_application_chooses_the_payment_of_a_deposit(app: Application) -> laravel::Result<()> {
    let events = event::fake().only::<PaymentConfirmed>();
    let phone = phone(&Arc::new(app), &["main"]).await;
    let payment = order(250_000, "order-1").await?;
    phone.deposit(2_500_000, json!({})).await;
    let id = newest().await;
    assert!(!confirm(id, Decision::default()).await?);
    assert!(!confirm(id, of("nobody")).await?);
    assert_eq!(waiting().await?[0].payment_id, "order-1");
    assert!(confirm(id, of("order-1")).await?);
    assert_eq!(verified(&payment).await, None);

    let other = order(250_000, "order-2").await?;
    assert!(confirm_payment("order-2", Some("admin:7")).await?);
    assert!(!confirm_payment("order-2", None).await?);
    assert_eq!(verified(&other).await, None);
    events
        .assert_dispatched_where::<PaymentConfirmed>(|event| event.payment_id == "order-2" && event.deposit.is_none());

    Ok(())
}

#[laravel::test(app = decides)]
async fn the_phone_can_only_report(app: Application) -> laravel::Result<()> {
    let phone = phone(&Arc::new(app), &["main"]).await;
    let payment = begin(250_000).await;
    phone.deposit(payable(&payment), json!({})).await;
    let deposit = newest().await;
    phone
        .ask("sync", json!({ "cards": [id("main").await] }))
        .await
        .assert_json_path("confirm", "application")
        .assert_json_path("automatic", false);
    let list = phone.inbox().await;
    assert_eq!(list["deposits"], json!([]));
    for (action, body) in [
        (
            "confirm",
            json!({ "payment": list["waiting"][0]["id"], "deposit": deposit }),
        ),
        ("dismiss", json!({ "deposit": deposit })),
        ("automatic", json!({ "on": true })),
    ] {
        phone
            .ask(action, body)
            .await
            .assert_forbidden()
            .assert_json_path("error", "application");
    }
    assert_eq!(status(&payment).await, "pending");
    assert_eq!(deposits(None).await?.len(), 1);

    Ok(())
}

#[laravel::test(app = decides)]
async fn a_held_deposit_is_told_after_the_app_knows_whose_it_is(app: Application) -> laravel::Result<()> {
    let events = event::fake().only::<DepositMatched>();
    let phone = phone(&Arc::new(app), &["main"]).await;
    let (ours, theirs) = (begin(250_000).await, begin(250_000).await);
    let hold = |name: &str| json!({ "sms_id": sha256(name), "hold": true });
    assert_eq!(phone.deposit(payable(&ours), hold("a")).await, "held");
    assert_eq!(phone.deposit(payable(&theirs), hold("b")).await, "held");
    events.assert_not_dispatched::<DepositMatched>();

    let settle = async |name: &str, ours: bool| {
        phone
            .done("settle", json!({ "sms_id": sha256(name), "ours": ours }))
            .await
    };
    assert!(settle("a", true).await);
    assert!(!settle("a", true).await);
    assert!(settle("b", false).await);
    events.assert_dispatched_times::<DepositMatched>(1);
    assert_eq!(status(&ours).await, "pending");
    let open = deposits(None).await?;
    assert_eq!(open.len(), 1);
    assert_eq!(open[0].status, DepositStatus::Review);

    Ok(())
}

#[laravel::test(app = decides)]
async fn the_manager_decides_with_the_api(app: Application) -> laravel::Result<()> {
    let app = Arc::new(app);
    let phone = phone(&app, &["main"]).await;
    let first = order(250_000, "order-1").await?;
    order(250_000, "order-2").await?;
    order(250_000, "order-3").await?;
    phone.deposit(payable(&first), json!({})).await;
    phone.deposit(2_500_000, json!({})).await;
    phone.deposit(990, json!({})).await;
    for path in ["deposits/1/confirm", "deposits/1/reject", "payments/order-1/confirm"] {
        app.post(format!("/admin/{path}"))
            .json(json!({}))
            .await
            .assert_forbidden();
    }
    app.get("/admin/deposits").await.assert_forbidden();
    app.get("/admin/payments").await.assert_forbidden();

    let get = async |path: &str| app.get(path).acting_as(&User).await;
    let post = async |path: String, body: serde_json::Value| app.post(path).acting_as(&User).json(body).await;
    let open = get("/admin/deposits").await.json()["deposits"].clone();
    let (less, rounded, exact) = (&open[0], &open[1], &open[2]);
    assert_eq!(exact["payment"], "order-1");
    assert!(less["payment"].is_null() && rounded["payment"].is_null());
    assert_eq!(
        get("/admin/payments").await.json()["payments"]
            .as_array()
            .unwrap()
            .len(),
        3
    );

    let decide = |deposit: &serde_json::Value, what: &str| format!("/admin/deposits/{}/{what}", deposit["id"]);
    post(decide(exact, "confirm"), json!({})).await.assert_no_content();
    post(decide(exact, "confirm"), json!({})).await.assert_status(409);
    post(decide(rounded, "confirm"), json!({ "payment": "order-2" }))
        .await
        .assert_no_content();
    post(decide(less, "reject"), json!({ "reason": "اشتباه" }))
        .await
        .assert_no_content();
    post("/admin/payments/order-3/confirm".into(), json!({}))
        .await
        .assert_no_content();
    get("/admin/deposits")
        .await
        .assert_exact_json(json!({ "deposits": [] }));
    get("/admin/deposits?status=rejected")
        .await
        .assert_json_path("deposits.0.decided_by", "7")
        .assert_json_path("deposits.0.reason", "اشتباه");
    get("/admin/deposits?status=other").await.assert_unprocessable();
    get("/admin/payments")
        .await
        .assert_exact_json(json!({ "payments": [] }));

    Ok(())
}
