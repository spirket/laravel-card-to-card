use laravel::container::Inject;

use laravel::config::Section;
use laravel::time::ExactDuration;
use laravel_pardakht::Money;

use crate::card::{Card, clean_sheba, is_valid, is_valid_account, is_valid_sheba};

/// The package's settings, which [`CardToCardServiceProvider`](crate::CardToCardServiceProvider) reads from the
/// environment. To set them in code, change the section in the application's `with_config`.
#[derive(Clone, Debug, PartialEq, Section)]
pub struct CardToCardConfig {
    /// The cards that customers pay to. With several, the customer chooses among those whose phone is connected.
    /// `CARD_TO_CARD_CARD`, `CARD_TO_CARD_HOLDER`, `CARD_TO_CARD_BANK`, `CARD_TO_CARD_ACCOUNT`, and `CARD_TO_CARD_SHEBA`
    /// set the first, whose id is `main`. The same names with `_2` at the end set the second, whose id is `card-2`, and
    /// so on up to `_20`.
    #[section(default = Vec::new())]
    pub cards: Vec<Card>,
    /// The name that the payment page and the app show. Without it, `APP_NAME`.
    #[env("CARD_TO_CARD_SHOP", default = "")]
    pub shop: String,
    /// The address of the shop's logo, a square picture, better with https.
    #[env("CARD_TO_CARD_LOGO", default = "")]
    pub logo: String,
    /// How long the customer has to pay.
    #[env("CARD_TO_CARD_MINUTES", minutes, default = 10)]
    pub pay_for: ExactDuration,
    /// How long no other payment gets the same amount. The time after `pay_for` is for an SMS that comes late.
    #[env("CARD_TO_CARD_RESERVE_MINUTES", minutes, default = 15)]
    pub reserve_for: ExactDuration,
    /// The most tomans that are added to an order to make its amount unique. The least is one.
    #[env("CARD_TO_CARD_MAX_EXTRA", default = 999)]
    pub max_extra: i64,
    /// Sends payments of this amount or more to a person. `CARD_TO_CARD_REVIEW_ABOVE` sets it in tomans, and zero
    /// confirms all of them.
    pub review_above: Option<Money>,
    /// Sends a deposit to a person when the balance in its SMS doesn't follow from the SMS before it, which catches
    /// forged messages.
    #[env("CARD_TO_CARD_CHECK_BALANCE", default = true)]
    pub check_balance: bool,
    /// After how long without a word from the phone the gateway stops taking payments. Android lets the app speak about
    /// every 15 minutes.
    #[env("CARD_TO_CARD_PHONE_TIMEOUT", minutes, default = 60)]
    pub phone_timeout: ExactDuration,
    /// For a bank whose message the app can't read by itself: regular expressions with the groups `amount` and, if the
    /// message has them, `balance`, `account`, and `unit`, such as `variz (?<amount>\d+) (?<unit>rial|toman)`. Digits are
    /// Latin and without separators when they are tried.
    #[section(default = Vec::new())]
    pub sms_patterns: Vec<String>,
    /// Where a manager downloads the app. An empty one shows no link.
    #[env(
        "CARD_TO_CARD_APP_URL",
        default = "https://spirket.github.io/laravel-card-to-card/fa/app/"
    )]
    pub app_url: String,
    /// Where the payment page and the app's requests are.
    #[env("CARD_TO_CARD_PATH", default = "card-to-card")]
    pub path: String,
}

impl CardToCardConfig {
    /// Removes what people write between the digits, and names the shop.
    pub(crate) fn cleaned(mut self, app_name: &str) -> Self {
        for card in &mut self.cards {
            card.number.retain(|digit| digit.is_ascii_digit());
            card.holder = card.holder.trim().to_owned();
            card.account = card.account.trim().to_owned();
            card.sheba = clean_sheba(&card.sheba);
        }
        if self.shop.is_empty() {
            app_name.clone_into(&mut self.shop);
        }

        self
    }

    /// Finds what is wrong, before a customer pays to a wrong card.
    pub(crate) fn check(&self) -> Result<(), String> {
        if self.cards.is_empty() {
            return Err("set CARD_TO_CARD_CARD and CARD_TO_CARD_HOLDER in .env".into());
        }
        for (place, card) in self.cards.iter().enumerate() {
            let Card {
                id,
                number,
                holder,
                account,
                sheba,
                ..
            } = card;
            if id.is_empty() || self.cards[..place].iter().any(|card| card.id == *id) {
                return Err(format!("each card needs an id of its own, and `{id}` isn't one"));
            }
            if !is_valid(number) {
                return Err(format!(
                    "the number of the card `{id}` is wrong. Check each digit, because the customers pay to it"
                ));
            }
            if holder.is_empty() {
                return Err(format!(
                    "the card `{id}` has no holder. The customers compare it with what their bank shows"
                ));
            }
            if !account.is_empty() && !is_valid_account(account) {
                return Err(format!(
                    "the account number of the card `{id}` must have only digits, with dots or dashes between them"
                ));
            }
            if !sheba.is_empty() && !is_valid_sheba(sheba) {
                return Err(format!(
                    "the Sheba of the card `{id}` is wrong. Check each digit, because the customers pay to it"
                ));
            }
        }
        if self.pay_for.as_secs() < 60 || self.reserve_for < self.pay_for {
            return Err("reserve_for must not be less than pay_for, which must be at least a minute".into());
        }
        if self.max_extra < 1 {
            return Err("max_extra must be at least 1".into());
        }

        Ok(())
    }

    pub(crate) fn has_card(&self, id: &str) -> bool {
        self.cards.iter().any(|card| card.id == id)
    }
}

/// The checked settings in the application's container.
pub struct Settings(pub CardToCardConfig);

/// The settings of the current application.
pub async fn settings() -> laravel::Result<Inject<Settings>> {
    laravel::resolve::<Settings>().await
}

/// A duration in whole seconds, as the tables have it.
pub fn seconds(duration: ExactDuration) -> i64 {
    i64::try_from(duration.as_secs()).unwrap_or(i64::MAX)
}
