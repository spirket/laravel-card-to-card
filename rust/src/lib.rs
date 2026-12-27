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
//!     providers.add(CardToCardServiceProvider);
//! })
//! # }
//! ```
//!
//! A payment starts and is verified as with every other gateway. Listen for [`PaymentConfirmed`] to deliver the order of a
//! customer who closed the page. [`phones_page`] adds the page that connects a phone,
//! and [`cards_page`] the one where a manager adds cards.

#![warn(missing_docs)]

mod card;
mod cards;
mod cards_page;
mod commands;
mod config;
mod gateway;
mod pay_page;
mod payments;
mod phone_api;
mod phones;
mod phones_page;
mod provider;

pub use card::{Card, CardError};
pub use cards::{add_card, cards, change_card, remove_card};
pub use cards_page::cards_page;
pub use config::CardToCardConfig;
pub use gateway::CardToCard;
pub use payments::{DepositNeedsReview, PaymentConfirmed, automatic, ready, set_automatic};
pub use phones::{PairingLink, Phone, connected, pair, phones, revoke};
pub use phones_page::phones_page;
pub use provider::CardToCardServiceProvider;

/// The gateway's name, and also the namespace of the views.
const NAME: &str = "card-to-card";

/// The current time in Unix seconds.
fn now() -> i64 {
    laravel::now().timestamp().as_second()
}
