use laravel::config::{Config, Env};
use laravel::container::{Container, Registrar};
use laravel::foundation::ServiceProvider;
use laravel::http::middleware::Throttle;
use laravel_pardakht::Money;

use crate::config::{Settings, settings};
use crate::{Card, CardToCardConfig, NAME, pay_page, phone_api};

laravel::db::migrations!(fn migrations = "database/migrations");

/// Installs the pages, the tables, and the commands. The gateway [`CardToCard`](crate::CardToCard) goes to
/// `PardakhtServiceProvider`.
#[derive(Clone, Copy, Debug, Default)]
pub struct CardToCardServiceProvider;

impl ServiceProvider for CardToCardServiceProvider {
    fn config(&self, config: &mut Config, env: &Env) {
        config.discover(env!("CARGO_CRATE_NAME"), env);
        let settings = config.section_mut::<CardToCardConfig>();
        for place in 1..=20 {
            let (id, end) = match place {
                1 => ("main".to_owned(), String::new()),
                _ => (format!("card-{place}"), format!("_{place}")),
            };
            let read = |name: &str| {
                env.get::<String>(&format!("CARD_TO_CARD_{name}{end}"))
                    .unwrap_or_default()
            };
            let number = read("CARD");
            if !number.is_empty() {
                settings.cards.push(Card {
                    id,
                    number,
                    holder: read("HOLDER"),
                    bank: read("BANK"),
                    account: read("ACCOUNT"),
                    sheba: read("SHEBA"),
                });
            }
        }
        settings.review_above = env
            .get("CARD_TO_CARD_REVIEW_ABOVE")
            .filter(|tomans| *tomans > 0)
            .map(Money::toman);
    }

    fn register(&self, app: &mut Registrar) {
        let config = app.config().section::<CardToCardConfig>().clone();
        let config = config.cleaned(&app.config().app.name);
        let path = format!("/{}", config.path.trim_matches('/'));
        app.instance(Settings(config));
        app.migrations().add(migrations());
        app.views().namespace(NAME, laravel::embed!("views"));
        app.discover(env!("CARGO_CRATE_NAME"));
        // Without the session: the page is opened by its long token, and the app signs its requests.
        app.routing().routes(move |route| {
            route.prefix(&path).group(|route| {
                route.get("/", pay_page::home);
                route.get("/fonts/{font}", pay_page::font);
                route.get("/pay/{token}", pay_page::show);
                route.get("/pay/{token}/status", pay_page::status);
                route.post("/pay/{token}/claim", pay_page::claim);
                route
                    .post("/app/pair", phone_api::pair)
                    .middleware(Throttle::per_minute(10).bucket("card-to-card-pair"));
                route.post("/app/{action}", phone_api::answer);
            });
        });
    }

    async fn boot(&self, _: &Container) -> laravel::Result<()> {
        settings()
            .await?
            .0
            .check()
            .map_err(|wrong| laravel::abort_with(500, format!("card-to-card: {wrong}")))
    }
}
