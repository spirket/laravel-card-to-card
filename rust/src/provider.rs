use std::fmt;
use std::sync::Arc;

use laravel::config::{Config, Env};
use laravel::container::{Container, Registrar};
use laravel::foundation::ServiceProvider;

use crate::CardToCardConfig;
use crate::config::{Resolver, Using};

/// Installs the service and the commands. It adds no route, page, or table: the application adds the routes with
/// [`phone_routes`](crate::phone_routes), [`payment_routes`](crate::payment_routes), and [`routes`](crate::routes), and
/// copies the rest with `card-to-card:publish`. The gateway [`CardToCard`](crate::CardToCard) goes to
/// `PardakhtServiceProvider`.
#[derive(Clone, Default)]
pub struct CardToCardServiceProvider {
    using: Option<Using>,
}

impl CardToCardServiceProvider {
    /// A provider with the settings of the application's configuration.
    pub fn new() -> Self {
        Self::default()
    }

    /// Gives the package the settings of the application, for example from its database. It is called in each operation
    /// with the settings of the configuration, and nothing of it is kept, so a change works without a restart:
    ///
    /// ```
    /// use std::time::Duration;
    ///
    /// use laravel_card_to_card::CardToCardServiceProvider;
    /// # async fn minutes_of_the_shop() -> laravel::Result<u64> { Ok(5) }
    ///
    /// CardToCardServiceProvider::new().settings_using(|mut config| async move {
    ///     config.pay_for = Duration::from_secs(60 * minutes_of_the_shop().await?).into();
    ///
    ///     Ok(config)
    /// });
    /// ```
    #[must_use]
    pub fn settings_using<F, Answer>(mut self, using: F) -> Self
    where
        F: Fn(CardToCardConfig) -> Answer + Send + Sync + 'static,
        Answer: Future<Output = laravel::Result<CardToCardConfig>> + Send + 'static,
    {
        self.using = Some(Arc::new(move |config| Box::pin(using(config))));

        self
    }
}

impl fmt::Debug for CardToCardServiceProvider {
    fn fmt(&self, formatter: &mut fmt::Formatter<'_>) -> fmt::Result {
        formatter
            .debug_struct("CardToCardServiceProvider")
            .field("asks_the_application", &self.using.is_some())
            .finish()
    }
}

impl ServiceProvider for CardToCardServiceProvider {
    fn config(&self, config: &mut Config, env: &Env) {
        config.discover(env!("CARGO_CRATE_NAME"), env);
    }

    fn register(&self, app: &mut Registrar) {
        app.instance(Resolver(self.using.clone()));
        app.discover(env!("CARGO_CRATE_NAME"));
    }

    async fn boot(&self, _: &Container) -> laravel::Result<()> {
        crate::config::fixed().check()
    }
}
