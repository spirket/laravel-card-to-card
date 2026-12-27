use std::pin::Pin;
use std::sync::Arc;
use std::time::Duration;

use laravel::config::Section;
use laravel::db::{self, Transaction};
use laravel::time::ExactDuration;
use laravel_pardakht::Money;
use serde::Serialize;

/// Who confirms a deposit that has the amount of a payment.
#[derive(Clone, Copy, Debug, Default, PartialEq, Eq, Serialize)]
#[serde(rename_all = "lowercase")]
pub enum ConfirmedBy {
    /// The phone confirms it by itself, and lets the shop do it in the app.
    #[default]
    Phone,
    /// The application decides. The phone only reports: [`DepositMatched`](crate::DepositMatched) tells the application,
    /// which calls [`confirm`](crate::confirm) or [`reject`](crate::reject).
    Application,
}

/// The package's settings. The application's `with_config` changes the defaults once, and
/// [`settings_using`](crate::CardToCardServiceProvider::settings_using) changes them in each operation. Nothing is read
/// from the environment.
#[derive(Clone, Debug, PartialEq, Section)]
pub struct CardToCardConfig {
    /// The name that the customer's JSON and the app have for this site. Without it, the name of the application.
    #[section(default = String::new())]
    pub shop: String,
    /// The address of the shop's logo, a square picture, better with https.
    #[section(default = String::new())]
    pub logo: String,
    /// The page of the application where the customer pays, with `{token}` in it, such as
    /// `https://shop.example/pay/{token}`. It becomes the payment's `redirect_url`. An application that shows the payment
    /// in place, as in an SPA, needs none.
    #[section(default = String::new())]
    pub pay_url: String,
    /// Who confirms a deposit.
    #[section(default = ConfirmedBy::Phone)]
    pub confirm: ConfirmedBy,
    /// How long the customer has to pay: 10 minutes otherwise.
    #[section(default = minutes(10))]
    pub pay_for: ExactDuration,
    /// How long no other payment gets the same amount: 15 minutes otherwise. The time after `pay_for` is for an SMS that
    /// comes late.
    #[section(default = minutes(15))]
    pub reserve_for: ExactDuration,
    /// The most tomans that are added to an order to make its amount unique: 999 otherwise. The least is one.
    #[section(default = 999)]
    pub max_extra: i64,
    /// Sends payments of this amount or more to a person. None or zero confirms all of them.
    pub review_above: Option<Money>,
    /// Sends a deposit to a person when the balance in its SMS doesn't follow from the SMS before it, which catches
    /// forged messages. It is on otherwise.
    #[section(default = true)]
    pub check_balance: bool,
    /// After how long without a word from the phone the gateway stops taking payments: an hour otherwise. Android lets
    /// the app speak about every 15 minutes.
    #[section(default = minutes(60))]
    pub phone_timeout: ExactDuration,
    /// For a bank whose message the app can't read by itself: regular expressions with the groups `amount` and, if the
    /// message has them, `balance`, `account`, `unit`, `payerCard`, and `payerName`, such as
    /// `variz (?<amount>\d+) (?<unit>rial|toman)`. Digits are Latin and without separators when they are tried.
    #[section(default = Vec::new())]
    pub sms_patterns: Vec<String>,
    /// The database connection of the tables. Without it, the application's default. Only `with_config` can change it and
    /// `tables`, because the migrations need them too.
    pub connection: Option<String>,
    /// The names of the tables.
    #[section(default = Tables::default())]
    pub tables: Tables,
}

/// The names of the tables, for the package and for the migrations that `card-to-card:publish` copies. On PostgreSQL a name
/// can have a schema, such as `payments.card_to_card_deposits`.
#[derive(Clone, Debug, PartialEq, Eq)]
#[allow(missing_docs, reason = "each is named after what it has")]
pub struct Tables {
    pub payments: String,
    pub deposits: String,
    pub cards: String,
    pub devices: String,
    pub amounts: String,
    pub options: String,
}

impl Default for Tables {
    fn default() -> Self {
        Self {
            payments: "card_to_card_payments".into(),
            deposits: "card_to_card_deposits".into(),
            cards: "card_to_card_cards".into(),
            devices: "card_to_card_devices".into(),
            amounts: "card_to_card_amounts".into(),
            options: "card_to_card_options".into(),
        }
    }
}

impl CardToCardConfig {
    /// Finds what is wrong, before a customer finds it.
    pub(crate) fn check(&self) -> laravel::Result<()> {
        let wrong = if self.pay_for.as_secs() < 60 || self.reserve_for < self.pay_for {
            "reserve_for must not be less than pay_for, which must be at least a minute"
        } else if self.max_extra < 1 {
            "max_extra must be at least 1"
        } else if !self.pay_url.is_empty() && !self.pay_url.contains("{token}") {
            "pay_url must have {token} in it"
        } else {
            return Ok(());
        };

        Err(laravel::Error::msg(format!("card-to-card: {wrong}")))
    }
}

/// What the application gave to `settings_using`.
pub type Using = Arc<dyn Fn(CardToCardConfig) -> Asked + Send + Sync>;

type Asked = Pin<Box<dyn Future<Output = laravel::Result<CardToCardConfig>> + Send>>;

/// The resolver in the application's container.
pub struct Resolver(pub Option<Using>);

/// The settings as they are now. The application is asked each time, so keep them only for one operation.
///
/// # Errors
///
/// Returns the errors of the application's resolver, and what is wrong with the settings.
pub async fn settings() -> laravel::Result<CardToCardConfig> {
    let own = fixed();
    let mut config = match &laravel::resolve::<Resolver>().await?.0 {
        Some(using) => using(own.clone()).await?,
        None => own.clone(),
    };
    if config.connection != own.connection || config.tables != own.tables {
        return Err(laravel::Error::msg(
            "card-to-card: only with_config can change connection and tables",
        ));
    }
    config.check()?;
    if config.shop.is_empty() {
        config.shop.clone_from(&laravel::config().app.name);
    }

    Ok(config)
}

impl CardToCardConfig {
    /// Whether a deposit of this amount always waits for a person.
    pub(crate) fn waits(&self, rials: i64) -> bool {
        self.review_above
            .is_some_and(|most| most.rials() != 0 && rials >= most.rials())
    }
}

/// The settings that the application has given once.
pub fn fixed() -> CardToCardConfig {
    laravel::config().section::<CardToCardConfig>().clone()
}

/// A query of one of the tables, on their connection.
pub fn table(name: impl FnOnce(Tables) -> String) -> db::Builder {
    let config = fixed();
    let query = db::table(name(config.tables));

    match config.connection {
        Some(connection) => query.connection(connection),
        None => query,
    }
}

/// Runs the callback in a transaction on the connection of the tables.
pub async fn transaction<T, F>(callback: F) -> laravel::Result<T>
where
    F: AsyncFnOnce(&mut Transaction<'_>) -> laravel::Result<T> + Clone,
{
    match fixed().connection {
        Some(name) => db::connection(&name)?.transaction_with_attempts(3, callback).await,
        None => db::transaction_with_attempts(3, callback).await,
    }
}

fn minutes(minutes: u64) -> ExactDuration {
    Duration::from_secs(minutes * 60).into()
}

/// A duration in whole seconds, as the tables have it.
pub fn seconds(duration: ExactDuration) -> i64 {
    i64::try_from(duration.as_secs()).unwrap_or(i64::MAX)
}
