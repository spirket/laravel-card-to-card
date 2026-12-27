#![allow(dead_code, reason = "each test file uses a part of it")]

use std::sync::Arc;

use base64::prelude::{BASE64_STANDARD, Engine};
use laravel::auth::{Authenticatable, UserProvider};
use laravel::db::{self, col};
use laravel::foundation::ApplicationBuilder;
use laravel::hash::PasswordHash;
use laravel::testing::TestResponse;
use laravel::testing::prelude::*;
use laravel::time::Timestamp;
use laravel_card_to_card::{
    Card, CardToCard, CardToCardConfig, CardToCardServiceProvider, add_card, cards, pair, payment_routes, phone_routes,
    routes,
};
use laravel_pardakht::{Callback, Code, Money, Order, PardakhtServiceProvider, Payment, start, verify};
use p256::ecdsa::signature::Signer;
use p256::ecdsa::{DerSignature, SigningKey};
use p256::elliptic_curve::Generate;
use p256::pkcs8::EncodePublicKey;
use rand::distr::{Alphanumeric, SampleString};
use serde_json::Value;
use sha2::{Digest, Sha256};

pub const NOON: i64 = 1_798_372_800; // 2026-12-27 12:00 UTC

laravel::db::migrations!(fn migrations = "database/migrations");

/// The migrations as an application has them after `card-to-card:publish migrations`.
pub fn tables() -> db::Migrations {
    migrations()
}

/// A manager of the application.
#[derive(Clone)]
pub struct User;

impl Authenticatable for User {
    type Id = i64;

    fn auth_id(&self) -> i64 {
        7
    }

    fn auth_password(&self) -> Option<&PasswordHash> {
        None
    }

    fn remember_token(&self) -> Option<&str> {
        None
    }
}

struct Users;

impl UserProvider for Users {
    type User = User;

    async fn find(&self, _: &i64) -> laravel::Result<Option<User>> {
        Ok(Some(User))
    }

    async fn find_for_login(&self, _: &str) -> laravel::Result<Option<User>> {
        Ok(None)
    }

    async fn update_password(&self, _: &User, _: &PasswordHash) -> laravel::Result<()> {
        Ok(())
    }

    async fn update_remember_token(&self, _: &User, _: &str) -> laravel::Result<()> {
        Ok(())
    }
}

pub fn site() -> Application {
    site_with(|_| {})
}

/// An application whose clock stands still.
pub fn site_with(change: impl Fn(&mut CardToCardConfig) + Send + Sync + 'static) -> Application {
    let app = configure(change).create();
    app.travel_to(noon());

    app
}

pub fn noon() -> Timestamp {
    Timestamp::from_second(NOON).unwrap()
}

/// An application with the package.
pub fn configure(change: impl Fn(&mut CardToCardConfig) + Send + Sync + 'static) -> ApplicationBuilder {
    configure_with(CardToCardServiceProvider::new(), change)
}

pub fn configure_with(
    provider: CardToCardServiceProvider,
    change: impl Fn(&mut CardToCardConfig) + Send + Sync + 'static,
) -> ApplicationBuilder {
    let url = std::env::var("CARD_TO_CARD_TEST_DATABASE_URL").unwrap_or_else(|_| "sqlite::memory:".into());
    Application::configure()
        .for_testing(env!("CARGO_MANIFEST_DIR"))
        .with_envs([("DATABASE_URL", url.as_str()), ("APP_URL", "http://localhost")])
        .with_providers(|providers| {
            providers.add(PardakhtServiceProvider::new().gateway(CardToCard));
            providers.add(provider);
        })
        .with_config(move |config, _| {
            change(config.section_mut::<CardToCardConfig>());
        })
        .with_services(|app| {
            app.instance(Users);
        })
        .with_auth(|auth, _| {
            auth.session::<Users>();
        })
        .with_migrations(tables())
        .with_routing(|routing, _| {
            routing.routes(|route| {
                route.prefix("/card-to-card").group(phone_routes);
                payment_routes(route);
            });
            routing.web(|route| {
                route.prefix("/admin").group(routes::<User>);
            });
        })
        .refresh_database()
}

pub fn now() -> i64 {
    laravel::now().timestamp().as_second()
}

pub fn new_key() -> (SigningKey, String) {
    let key = SigningKey::generate();
    let public = key.verifying_key().to_public_key_der().unwrap();

    (key, BASE64_STANDARD.encode(public.as_bytes()))
}

pub async fn pair_with(app: &Application, code: &str, key: &str) -> TestResponse {
    app.post("/card-to-card/app/pair")
        .json(json!({ "code": code, "public_key": key }))
        .await
}

pub async fn add(number: &str, holder: &str) -> String {
    let card = Card {
        number: number.into(),
        holder: holder.into(),
        ..Card::default()
    };

    add_card(card).await.unwrap().unwrap().id
}

/// The id of the card `main` or `second`, which the first use adds. Any other text is an id itself.
pub async fn id(card: &str) -> String {
    const NUMBERS: [&str; 2] = ["6037-9912-3456-7893", "6104331234567890"];
    let place = match card {
        "main" => 0,
        "second" => 1,
        id => return id.into(),
    };
    if cards().await.unwrap().is_empty() {
        for number in NUMBERS {
            add(number, "سارا احمدی").await;
        }
    }

    cards().await.unwrap()[place].id.clone()
}

/// A connected phone with its key.
#[derive(Clone)]
pub struct TestPhone {
    pub app: Arc<Application>,
    pub id: i64,
    pub key: SigningKey,
}

/// Pairs a phone that gets the SMS of the cards.
pub async fn phone(app: &Arc<Application>, cards: &[&str]) -> TestPhone {
    id("main").await;
    let (key, public) = new_key();
    let paired = pair_with(app, &pair("test").await.unwrap().code, &public).await;
    paired.assert_ok();
    let phone = TestPhone {
        app: Arc::clone(app),
        id: paired.json()["device"].as_i64().unwrap(),
        key,
    };
    phone.sync(cards).await;

    phone
}

impl TestPhone {
    pub async fn sync(&self, cards: &[&str]) {
        let mut ids = Vec::new();
        for card in cards {
            ids.push(id(card).await);
        }
        self.ask("sync", json!({ "cards": ids })).await.assert_ok();
    }

    pub async fn ask(&self, action: &str, body: Value) -> TestResponse {
        self.ask_as(action, action, body, now()).await
    }

    /// Sends a request to `action` that was signed for another one.
    pub async fn ask_as(&self, action: &str, signed: &str, body: Value, at: i64) -> TestResponse {
        let body = body.to_string();
        let signature: DerSignature = self.key.sign(format!("{signed}\n{at}\n{}", sha256(&body)).as_bytes());

        self.app
            .post(format!("/card-to-card/app/{action}"))
            .header("content-type", "application/json")
            .header("x-card-to-card-device", self.id.to_string())
            .header("x-card-to-card-time", at.to_string())
            .header("x-card-to-card-signature", BASE64_STANDARD.encode(signature.as_bytes()))
            .body(body)
            .await
    }

    /// Tells the site about one deposit, and returns what became of it.
    pub async fn deposit(&self, rials: i64, with: Value) -> String {
        let mut deposit = deposit(rials).await;
        for (name, value) in with.as_object().into_iter().flatten() {
            deposit[name] = value.clone();
        }
        deposit["card"] = id(deposit["card"].as_str().unwrap()).await.into();
        let answer = self.ask("deposits", json!({ "deposits": [deposit] })).await;
        answer.assert_ok();

        answer.json()["deposits"][0]["status"].as_str().unwrap().to_owned()
    }

    pub async fn inbox(&self) -> Value {
        let answer = self.ask("inbox", json!({})).await;
        answer.assert_ok();

        answer.json()
    }

    pub async fn done(&self, action: &str, body: Value) -> bool {
        let answer = self.ask(action, body).await;
        answer.assert_ok();

        answer.json()["done"].as_bool().unwrap()
    }
}

pub async fn deposit(rials: i64) -> Value {
    json!({
        "sms_id": sha256(&random()), "card": id("main").await, "sender": "+989830009417", "amount": rials,
        "balance_follows": true, "received_at": now(),
    })
}

pub fn random() -> String {
    Alphanumeric.sample_string(&mut rand::rng(), 20)
}

pub fn sha256(text: &str) -> String {
    Sha256::digest(text).iter().map(|byte| format!("{byte:02x}")).collect()
}

pub async fn order(tomans: i64, id: &str) -> laravel_pardakht::Result<Payment> {
    start(Order {
        id: id.into(),
        amount: Money::toman(tomans),
        callback_url: "https://shop.test/callback?order=7".into(),
        ..Default::default()
    })
    .await
}

pub async fn begin(tomans: i64) -> Payment {
    order(tomans, &random()).await.unwrap()
}

pub fn payable(payment: &Payment) -> i64 {
    payment.meta("payable").parse().unwrap()
}

/// Asks for the payment as its customer's page does.
pub async fn show(app: &Application, payment: &Payment) -> TestResponse {
    app.get(format!("/payments/{}", payment.token)).await
}

/// The code with which a payment isn't paid, or none when it is.
pub async fn verified(payment: &Payment) -> Option<Code> {
    verified_with(payment, None).await
}

pub async fn verified_with(payment: &Payment, callback: Option<Callback>) -> Option<Code> {
    match verify(payment, callback).await {
        Ok(payment) => {
            assert!(payment.paid());
            None
        }
        Err(error) => Some(error.code),
    }
}

pub async fn status(payment: &Payment) -> String {
    db::table("card_to_card_payments")
        .filter(col("token").eq(payment.token.as_str()))
        .value("status")
        .await
        .unwrap()
        .unwrap()
}
