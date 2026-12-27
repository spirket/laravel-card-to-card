//! Card to card payments for Laravel Rust, for shops without a payment gateway. The customer transfers an amount that no
//! other payment has, and an app on the shop's own phone reads the bank's deposit SMS and confirms the payment.
//!
//! It is a gateway of [`laravel_pardakht`], so the application needs both providers:
//!
//! ```
//! use laravel::Application;
//! use laravel_card_to_card::{CardToCard, CardToCardServiceProvider};
//! use laravel_pardakht::PardakhtServiceProvider;
//!
//! # fn configure() -> laravel::foundation::ApplicationBuilder {
//! Application::configure().with_providers(|providers| {
//!     providers.add(PardakhtServiceProvider::new().gateway(CardToCard));
//!     providers.add(CardToCardServiceProvider::new());
//! })
//! # }
//! ```
//!
//! A payment starts and is verified as with every other gateway. Listen for [`PaymentConfirmed`] to deliver the order of a
//! customer who closed the page. [`add_card`] adds a card, and [`pair`] connects a phone, or [`pair_iphone`] an iPhone.
//!
//! The crate adds no route, page, or table by itself. [`phone_routes`], [`payment_routes`], and [`routes`] are the JSON
//! API for the app, the customer, and the shop's manager, and `card-to-card:publish` copies the migrations and sample
//! pages into the application.

#![warn(missing_docs)]

mod api;
mod card;
mod cards;
mod commands;
mod config;
mod deposits;
mod gateway;
mod iphone;
mod payments;
mod phone_api;
mod phones;
mod provider;
mod publish;
mod sms;

pub use api::{payment_routes, routes};
pub use card::{Card, CardError};
pub use cards::{add_card, cards, change_card, remove_card};
pub use config::{CardToCardConfig, ConfirmedBy, Tables, settings};
pub use deposits::{
    Decision, Deposit, DepositMatched, DepositNeedsReview, DepositStatus, PaymentConfirmed, automatic, confirm,
    confirm_payment, deposits, reject, set_automatic,
};
pub use gateway::CardToCard;
pub use iphone::{IPhoneKey, SmsKind, pair_iphone};
pub use payments::{CardPayment, PaymentStatus, WaitingPayment, claim, payment, ready, waiting};
pub use phone_api::phone_routes;
pub use phones::{PairingLink, Phone, connected, pair, phones, revoke};
pub use provider::CardToCardServiceProvider;

/// The gateway's name, and also what the callback has the token under.
const NAME: &str = "card-to-card";

/// The current time in Unix seconds.
fn now() -> i64 {
    laravel::now().timestamp().as_second()
}
