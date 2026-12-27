mod app;

use std::collections::HashSet;
use std::sync::Arc;

use app::{NOON, begin, order, page, payable, phone, sha256, site, site_with, verified, verified_with};
use laravel::event::{self, Event};
use laravel::testing::prelude::*;
use laravel_card_to_card::{CardToCardConfig, CardToCardServiceProvider, DepositNeedsReview, PaymentConfirmed};
use laravel_pardakht::{Callback, Code, Money, Status, available, verify};

fn extra(tomans: i64) -> Application {
    site_with(move |config| config.max_extra = tomans)
}

fn extra_of_1() -> Application {
    extra(1)
}

fn extra_of_5() -> Application {
    extra(5)
}

fn extra_of_20() -> Application {
    extra(20)
}

fn extra_of_100() -> Application {
    extra(100)
}

fn without_the_balance() -> Application {
    site_with(|config| config.check_balance = false)
}

fn with_a_limit() -> Application {
    site_with(|config| config.review_above = Some(Money::toman(200_000)))
}

async fn refused(tomans: i64) -> Code {
    order(tomans, &app::random()).await.unwrap_err().code
}

#[laravel::test(app = extra_of_20)]
async fn the_amount_is_more_than_the_order_and_never_the_same_for_15_minutes(app: Application) {
    let app = Arc::new(app);
    phone(&app, &["main"]).await;
    let mut seen = HashSet::new();
    for _ in 0..20 {
        let rials = payable(&begin(250_000).await);
        assert!((2_500_001..=2_500_200).contains(&rials) && rials % 10 == 0, "{rials}");
        assert!(seen.insert(rials), "{rials} twice");
    }

    app.travel(15.minutes());
    assert_eq!(refused(250_000).await, Code::TooManyRequests);

    app.travel(1.second());
    assert!(seen.contains(&payable(&begin(250_000).await)));
}

#[laravel::test(app = extra_of_5)]
async fn orders_of_near_amounts_do_not_share_an_amount(app: Application) {
    phone(&Arc::new(app), &["main"]).await;
    let mut seen = HashSet::new();
    for tomans in [1000, 1001, 1002, 1000, 1001] {
        seen.insert(payable(&begin(tomans).await));
    }
    assert_eq!(seen.len(), 5);
}

#[laravel::test(app = extra_of_100)]
async fn an_amount_is_not_a_round_number(app: Application) {
    phone(&Arc::new(app), &["main"]).await;
    for _ in 0..99 {
        assert_ne!(payable(&begin(250_000).await) % 1000, 0);
    }
    assert_eq!(refused(250_000).await, Code::TooManyRequests);
}

#[laravel::test(app = site)]
async fn the_customer_pays_to_any_of_the_cards(app: Application) {
    let app = Arc::new(app);
    let phone = phone(&app, &["main", "second"]).await;
    let payment = begin(250_000).await;

    app.get(page(&payment))
        .await
        .assert_ok()
        .assert_see_html(r#"data-copy="6037991234567893""#)
        .assert_see_html(r#"data-copy="6104331234567890""#);
    assert_eq!(phone.inbox().await["waiting"][0]["cards"], json!(["main", "second"]));
    assert_eq!(
        phone.deposit(payable(&payment), json!({ "card": "second" })).await,
        "matched"
    );
    app.assert_database_has(
        "card_to_card_payments",
        json!({ "token": payment.token, "card": "second" }),
    )
    .await;
}

#[laravel::test(app = site)]
async fn only_the_cards_of_a_connected_phone_are_shown(app: Application) {
    let app = Arc::new(app);
    phone(&app, &["second"]).await;
    app.get(page(&begin(250_000).await))
        .await
        .assert_ok()
        .assert_see_html(r#"data-copy="6104331234567890""#)
        .assert_dont_see_html("6037991234567893");
}

#[laravel::test(app = extra_of_1)]
async fn an_amount_is_for_one_payment_on_all_the_cards(app: Application) {
    phone(&Arc::new(app), &["main", "second"]).await;
    begin(250_000).await;
    assert_eq!(refused(250_000).await, Code::TooManyRequests);
}

#[laravel::test(app = site)]
async fn a_payment_is_not_unpaid_until_the_phones_of_all_its_cards_were_heard(app: Application) {
    let app = Arc::new(app);
    let (first, second) = (phone(&app, &["main"]).await, phone(&app, &["second"]).await);
    let payment = begin(250_000).await;
    app.travel(20.minutes());

    first.sync(&["main"]).await;
    assert_eq!(verified(&payment).await, Some(Code::InProgress));
    second.sync(&["second"]).await;
    assert_eq!(verified(&payment).await, Some(Code::NotPaid));
}

#[laravel::test(app = site)]
async fn a_deposit_confirms_the_payment(app: Application) -> laravel::Result<()> {
    let app = Arc::new(app);
    let events = event::fake().only::<PaymentConfirmed>();
    let phone = phone(&app, &["main"]).await;
    let payment = order(250_000, "order-1").await?;
    let other = begin(250_000).await;
    assert_eq!(verified(&payment).await, Some(Code::InProgress));

    app.travel(3.minutes());
    assert_eq!(phone.deposit(payable(&payment), json!({})).await, "matched");
    let paid = verify(&payment, Callback::from([("card-to-card", &payment.token)])).await?;
    assert_eq!((paid.status, paid.amount), (Status::Paid, Money::toman(250_000)));
    assert!(!paid.tracking_code.is_empty());
    assert_eq!(verified(&other).await, Some(Code::InProgress));
    events.assert_dispatched_where::<PaymentConfirmed>(|event| event.payment_id == "order-1" && !event.by_hand);

    Ok(())
}

#[laravel::test(app = site)]
async fn the_same_sms_counts_once(app: Application) {
    let app = Arc::new(app);
    let phone = phone(&app, &["main"]).await;
    let rials = payable(&begin(250_000).await);
    let sms = json!({ "sms_id": sha256("one") });
    assert_eq!(phone.deposit(rials, sms.clone()).await, "matched");
    assert_eq!(phone.deposit(rials, sms).await, "matched");
    app.assert_database_count("card_to_card_deposits", 1).await;

    // Another transfer of the same amount is not for the payment that is already paid.
    assert_eq!(phone.deposit(rials, json!({})).await, "unmatched");
}

#[laravel::test(app = site)]
async fn deposits_at_the_same_time_pay_once(app: Application) {
    let app = Arc::new(app);
    let events = event::fake().only::<PaymentConfirmed>();
    let phone = phone(&app, &["main"]).await;
    let rials = payable(&begin(250_000).await);
    let (first, second) = tokio::join!(phone.deposit(rials, json!({})), phone.deposit(rials, json!({})));
    assert_eq!(
        HashSet::from([&*first, &*second]),
        HashSet::from(["matched", "unmatched"])
    );
    events.assert_dispatched_times::<PaymentConfirmed>(1);
}

fn with_a_failing_listener() -> Application {
    app::configure(|_| {})
        .with_events(|events, _| {
            events.listen(async |_: Event<PaymentConfirmed>| Err::<(), _>(laravel::Error::msg("no mail server")));
        })
        .create()
}

#[laravel::test(app = with_a_failing_listener)]
async fn a_failing_listener_does_not_lose_the_payment(app: Application) {
    app.travel_to(app::noon());
    let phone = phone(&Arc::new(app), &["main"]).await;
    let payment = begin(250_000).await;
    assert_eq!(phone.deposit(payable(&payment), json!({})).await, "matched");
    assert_eq!(verified(&payment).await, None);
}

#[laravel::test(app = site)]
async fn a_rounded_amount_waits_for_a_person(app: Application) {
    let events = event::fake().only::<PaymentConfirmed>().only::<DepositNeedsReview>();
    let phone = phone(&Arc::new(app), &["main"]).await;
    let payment = begin(250_000).await;
    assert_eq!(phone.deposit(2_500_000, json!({})).await, "unmatched");
    events.assert_dispatched_where::<DepositNeedsReview>(|event| {
        event.amount == Money::rial(2_500_000) && event.payment_id.is_none()
    });

    let list = phone.inbox().await;
    let ids = json!({ "payment": list["waiting"][0]["id"], "deposit": list["deposits"][0]["id"] });
    assert!(phone.done("confirm", ids.clone()).await);
    assert!(!phone.done("confirm", ids).await);
    assert_eq!(verified(&payment).await, None);
    events.assert_dispatched_where::<PaymentConfirmed>(|event| event.by_hand);
    let list = phone.inbox().await;
    assert_eq!((&list["deposits"], &list["waiting"]), (&json!([]), &json!([])));
    assert_eq!(list["paid"].as_array().unwrap().len(), 1);
}

#[laravel::test(app = site)]
async fn one_deposit_cannot_confirm_two_payments(app: Application) {
    let phone = phone(&Arc::new(app), &["main"]).await;
    begin(250_000).await;
    begin(250_000).await;
    phone.deposit(2_500_000, json!({})).await;
    let list = phone.inbox().await;
    let ids = |place: usize| json!({ "payment": list["waiting"][place]["id"], "deposit": list["deposits"][0]["id"] });
    assert!(phone.done("confirm", ids(0)).await);
    assert!(!phone.done("confirm", ids(1)).await);
    assert_eq!(phone.inbox().await["waiting"].as_array().unwrap().len(), 1);
}

#[laravel::test(app = site)]
async fn a_dismissed_deposit_leaves_the_list(app: Application) {
    let phone = phone(&Arc::new(app), &["main"]).await;
    phone.deposit(999_990, json!({})).await;
    let id = json!({ "deposit": phone.inbox().await["deposits"][0]["id"] });
    assert!(phone.done("dismiss", id.clone()).await);
    assert!(!phone.done("dismiss", id).await);
    assert_eq!(phone.inbox().await["deposits"], json!([]));
}

#[laravel::test(app = site)]
async fn a_balance_that_does_not_follow_waits_for_a_person(app: Application) {
    let app = Arc::new(app);
    let phone = phone(&app, &["main"]).await;
    let payment = begin(250_000).await;
    let forged = json!({ "balance_follows": false });
    assert_eq!(phone.deposit(payable(&payment), forged).await, "review");
    app.travel(2.hours());
    phone.sync(&["main"]).await;
    // The money may be there, so the payment has not failed.
    assert_eq!(verified(&payment).await, Some(Code::InProgress));
    let list = phone.inbox().await;
    assert_eq!(list["deposits"][0]["review"], true);
    assert_eq!(list["deposits"][0]["payment"], list["waiting"][0]["id"]);
}

#[laravel::test(app = site)]
async fn an_unknown_balance_is_fine(app: Application) {
    let phone = phone(&Arc::new(app), &["main"]).await;
    let rials = payable(&begin(250_000).await);
    assert_eq!(
        phone.deposit(rials, json!({ "balance_follows": null })).await,
        "matched"
    );
}

#[laravel::test(app = without_the_balance)]
async fn the_balance_check_can_be_off(app: Application) {
    let phone = phone(&Arc::new(app), &["main"]).await;
    let rials = payable(&begin(250_000).await);
    assert_eq!(
        phone.deposit(rials, json!({ "balance_follows": false })).await,
        "matched"
    );
}

#[laravel::test(app = with_a_limit)]
async fn a_large_payment_waits_for_a_person(app: Application) {
    let phone = phone(&Arc::new(app), &["main"]).await;
    assert_eq!(phone.deposit(payable(&begin(200_000).await), json!({})).await, "review");
    assert_eq!(
        phone.deposit(payable(&begin(100_000).await), json!({})).await,
        "matched"
    );
}

#[laravel::test(app = site)]
async fn the_time_of_the_sms_decides_and_not_the_time_it_reached_the_site(app: Application) {
    let app = Arc::new(app);
    let phone = phone(&app, &["main"]).await;
    let (late, too_late) = (begin(250_000).await, begin(250_000).await);
    app.travel(3.hours());
    let at = |minute: i64| json!({ "received_at": NOON + minute * 60 });
    assert_eq!(phone.deposit(payable(&late), at(14)).await, "matched");
    assert_eq!(phone.deposit(payable(&too_late), at(16)).await, "unmatched");
    assert_eq!(verified(&late).await, None);
}

#[laravel::test(app = site)]
async fn a_deposit_before_the_payment_or_to_another_card_does_not_count(app: Application) {
    let phone = phone(&Arc::new(app), &["main"]).await;
    let rials = payable(&begin(250_000).await);
    phone.sync(&["main", "second"]).await; // the page didn't show the second card
    let early = json!({ "received_at": NOON - 120 });
    assert_eq!(phone.deposit(rials, early).await, "unmatched");
    assert_eq!(phone.deposit(rials, json!({ "card": "second" })).await, "unmatched");
    assert_eq!(phone.deposit(rials - 10, json!({})).await, "unmatched");
}

#[laravel::test(app = site)]
async fn an_unpaid_payment_fails_only_after_the_phone_spoke_again(app: Application) {
    let app = Arc::new(app);
    let phone = phone(&app, &["main"]).await;
    let payment = begin(250_000).await;
    app.travel(16.minutes());
    assert_eq!(verified(&payment).await, Some(Code::InProgress));
    phone.sync(&["main"]).await;
    let error = verify(&payment, None).await.unwrap_err();
    assert_eq!((error.code, error.status), (Code::NotPaid, Some(Status::Failed)));

    // A person can still confirm it.
    let id = json!({ "payment": phone.inbox().await["waiting"][0]["id"] });
    assert!(phone.done("confirm", id).await);
    assert_eq!(verified(&payment).await, None);
}

#[laravel::test(app = site)]
async fn a_payment_does_not_start_without_a_connected_phone(app: Application) -> laravel::Result<()> {
    let app = Arc::new(app);
    assert_eq!(refused(1000).await, Code::GatewayUnreachable);
    assert!(available(Money::toman(1000)).await?.is_empty());

    phone(&app, &["main"]).await;
    assert_eq!(available(Money::toman(1000)).await?[0].name, "card-to-card");
    assert!(available(Money::rial(10_005)).await?.is_empty());

    app.travel(61.minutes());
    assert_eq!(refused(1000).await, Code::GatewayUnreachable);

    Ok(())
}

#[laravel::test(app = site)]
async fn a_payment_is_not_verified_as_another(app: Application) {
    let phone = phone(&Arc::new(app), &["main"]).await;
    let mut first = begin(250_000).await;
    phone.deposit(payable(&first), json!({})).await;
    let mut unpaid = begin(900_000).await;
    let callback = Callback::from([("card-to-card", &first.token)]);
    assert_eq!(
        verified_with(&unpaid, Some(callback)).await,
        Some(Code::CallbackMismatch)
    );
    unpaid.token.clone_from(&first.token);
    assert_eq!(verified(&unpaid).await, Some(Code::PaymentNotFound));
    first.amount = Money::toman(900_000);
    assert_eq!(verified(&first).await, Some(Code::AmountMismatch));
}

#[laravel::test(app = site)]
async fn an_id_is_used_once(app: Application) {
    phone(&Arc::new(app), &["main"]).await;
    order(1000, "a").await.unwrap();
    assert_eq!(order(1000, "a").await.unwrap_err().code, Code::DuplicateOrder);
}

const SHEBA: &str = "IR110620000000123456789012";

#[test]
fn the_environment_has_several_cards() {
    Application::configure()
        .for_testing(env!("CARGO_MANIFEST_DIR"))
        .with_envs([
            ("DATABASE_URL", "sqlite::memory:"),
            ("CARD_TO_CARD_CARD", "6037991234567893"),
            ("CARD_TO_CARD_HOLDER", "سارا"),
            ("CARD_TO_CARD_ACCOUNT", "0101234567001"),
            ("CARD_TO_CARD_CARD_3", "6104331234567890"),
            ("CARD_TO_CARD_HOLDER_3", "سارا"),
            ("CARD_TO_CARD_SHEBA_3", SHEBA),
        ])
        .with_providers(|providers| {
            providers.add(CardToCardServiceProvider);
        })
        .with_config(|config, _| {
            let cards = &config.section_mut::<CardToCardConfig>().cards;
            assert_eq!(
                cards.iter().map(|card| card.id.as_str()).collect::<Vec<_>>(),
                ["main", "card-3"]
            );
            assert_eq!(
                (cards[0].account.as_str(), cards[1].sheba.as_str()),
                ("0101234567001", SHEBA)
            );
        })
        .create();
}

fn with_account() -> Application {
    site_with(|config| {
        config.cards[0].account = "0101-234567.001".into();
        config.cards[0].sheba = "11 0620 0000 0012 3456 7890 12".into();
    })
}

#[laravel::test(app = with_account)]
async fn the_page_shows_the_account_and_the_sheba(app: Application) {
    let app = Arc::new(app);
    phone(&app, &["main", "second"]).await;
    app.get(page(&begin(250_000).await))
        .await
        .assert_ok()
        .assert_see_html(r#"data-copy="0101-234567.001""#)
        .assert_see_html(&format!(r#"data-copy="{SHEBA}""#))
        .assert_see_html("شماره حساب و شبا</summary>")
        .assert_see("IR۱۱ ۰۶۲۰");
}

fn extra_of_3() -> Application {
    site_with(|config| config.max_extra = 3)
}

#[laravel::test(app = extra_of_3)]
async fn an_amount_of_the_last_days_is_used_last(app: Application) {
    let app = Arc::new(app);
    let phone = phone(&app, &["main"]).await;
    let first = payable(&begin(250_000).await);
    app.travel(1.hour());
    phone.sync(&["main"]).await;
    for _ in 0..2 {
        assert_ne!(payable(&begin(250_000).await), first);
    }
    assert_eq!(payable(&begin(250_000).await), first);
}
