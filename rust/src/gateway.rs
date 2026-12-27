use async_trait::async_trait;
use laravel_pardakht::{
    Callback, Client, Code, Eligibility, Error, Gateway, Info, Kind, Money, Order, Payment, Result,
};

use crate::config::settings;
use crate::{NAME, payments};

/// The gateway `card-to-card` of [`laravel_pardakht`]. It needs
/// [`CardToCardServiceProvider`](crate::CardToCardServiceProvider) too.
#[derive(Clone, Copy, Debug, Default)]
pub struct CardToCard;

#[async_trait]
impl Gateway for CardToCard {
    fn info(&self) -> Info {
        Info {
            toman: true,
            ..Info::new(NAME, NAME, "کارت به کارت", Kind::Bank)
        }
    }

    /// Gives the payment an amount of its own.
    async fn start(&self, _: &Client, order: &Order, payment: &mut Payment) -> Result<()> {
        let config = settings().await.map_err(broken)?;
        let reserved = payments::reserve(&config, order).await?;
        // An application that shows the payment in place has no page for it.
        payment.redirect_url = config.pay_url.replace("{token}", &reserved.token);
        payment.token = reserved.token;
        payment.meta = [
            ("payable".to_owned(), reserved.payable.to_string()),
            ("expires_at".to_owned(), reserved.expires_at.to_string()),
        ]
        .into();

        Ok(())
    }

    /// Tells whether the money came.
    async fn verify(&self, _: &Client, payment: &mut Payment, callback: Option<&Callback>) -> Result<()> {
        let token = callback.map_or("", |callback| callback.get(NAME));
        if !token.is_empty() && token != payment.token {
            return Err(fail(Code::CallbackMismatch, "the callback has another token"));
        }

        payments::check(payment).await
    }

    fn asks_eligibility(&self) -> bool {
        true
    }

    /// Leaves the gateway out of a checkout page while no phone is connected.
    async fn eligible(&self, _: &Client, _: Money) -> Result<Eligibility> {
        Ok(Eligibility {
            eligible: payments::ready().await.map_err(broken)?,
            ..Eligibility::default()
        })
    }
}

pub fn fail(code: Code, message: impl Into<String>) -> Error {
    Error::new(code, "", message)
}

/// The error of a payment when the site's own database fails. Its details go only to the site's log.
pub fn broken(error: laravel::Error) -> Error {
    laravel::report(error);

    fail(Code::UnknownError, "the site's database didn't answer")
}
