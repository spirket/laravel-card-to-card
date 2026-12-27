mod app;

use std::path::PathBuf;
use std::sync::Arc;
use std::sync::atomic::{AtomicU64, Ordering};
use std::time::Duration;
use std::{env, fs, process};

use app::{add, begin, configure_with, phone, show};
use laravel::config::database::ConnectionConfig;
use laravel::db;
use laravel::foundation::ApplicationBuilder;
use laravel::testing::prelude::*;
use laravel_card_to_card::{
    CardToCard, CardToCardConfig, CardToCardServiceProvider, Decision, cards, confirm, deposits, pair, settings,
};
use laravel_pardakht::PardakhtServiceProvider;

/// An application that has only installed the package.
fn bare_with(provider: CardToCardServiceProvider) -> ApplicationBuilder {
    Application::configure()
        .for_testing(env!("CARGO_MANIFEST_DIR"))
        .with_envs([("DATABASE_URL", "sqlite::memory:"), ("APP_URL", "http://localhost")])
        .with_providers(|providers| {
            providers.add(PardakhtServiceProvider::new().gateway(CardToCard));
            providers.add(provider);
        })
}

fn bare() -> Application {
    bare_with(CardToCardServiceProvider::new()).refresh_database().create()
}

#[laravel::test(app = bare)]
async fn nothing_is_loaded_by_itself(app: Application) -> laravel::Result<()> {
    assert!(db::table("card_to_card_payments").exists().await.is_err());
    app.get("/card-to-card").await.assert_not_found();
    let error = pair("test").await.unwrap_err();
    assert!(error.to_string().contains("phone_routes"), "{error}");

    Ok(())
}

fn directory(name: &str) -> PathBuf {
    env::temp_dir().join(format!("card-to-card-{}-{name}", process::id()))
}

fn in_a_directory() -> Application {
    bare_with(CardToCardServiceProvider::new())
        .with_config(|config, _| {
            config.app.base_path = directory("published");
            config.section_mut::<CardToCardConfig>().tables.payments = "shop_payments".into();
        })
        .with_routing(|routing, _| {
            routing.web(|route| {
                route.view("/pay/{token}", "vendor.card-to-card.pay");
            });
        })
        .create()
}

#[laravel::test(app = in_a_directory)]
async fn the_files_are_published(app: Application) -> laravel::Result<()> {
    let directory = directory("published");
    fs::create_dir_all(&directory)?;
    let run = async |line: &str| {
        app.command(line).await.assert_successful();
    };
    run("card-to-card:publish migrations").await;
    run("card-to-card:publish views").await;
    app.command("card-to-card:publish other").await.assert_failed();

    let read = |path: &str| fs::read_to_string(directory.join(path)).unwrap_or_else(|error| panic!("{path}: {error}"));
    let source = read("database/migrations/2026_12_30_000000_add_decisions_to_card_to_card_tables.rs");
    assert!(source.contains("\"shop_payments\"") && source.contains("\"card_to_card_deposits\""));
    for page in ["pay", "cards", "phones", "deposits"] {
        assert!(read(&format!("resources/views/vendor/card-to-card/{page}.html")).contains("</html>"));
    }

    // What the application changed stays, unless it says otherwise.
    let script = "public/vendor/card-to-card/pay.js";
    assert!(read(script).contains("payable"));
    fs::write(directory.join(script), "mine")?;
    run("card-to-card:publish views").await;
    assert_eq!(read(script), "mine");
    run("card-to-card:publish views --force").await;
    assert!(read(script).contains("payable"));
    app.get("/pay/abc").await.assert_ok().assert_see("پرداخت کارت به کارت");
    fs::remove_dir_all(directory)?;

    Ok(())
}

fn with_another_database() -> Application {
    bare_with(CardToCardServiceProvider::new())
        .with_migrations(app::tables())
        .with_config(|config, _| {
            let file = directory("money.sqlite");
            let _ = fs::remove_file(&file);
            config.database.add_connection(
                "money",
                ConnectionConfig::new(format!("sqlite://{}?mode=rwc", file.display())),
            );
            let section = config.section_mut::<CardToCardConfig>();
            section.connection = Some("money".into());
            section.tables.cards = "shop_cards".into();
        })
        .create()
}

#[laravel::test(app = with_another_database)]
async fn the_tables_have_the_names_and_the_connection_of_the_settings(_app: Application) -> laravel::Result<()> {
    let money = db::connection("money")?;
    db::using_connection("money", db::migrate()).await?;
    money.schema().rename("card_to_card_cards", "shop_cards").await?;
    add("5022291234567897", "سارا").await;
    assert_eq!(cards().await?.len(), 1);
    assert!(db::table("shop_cards").connection("money").exists().await?);
    assert!(deposits(None).await?.is_empty());
    assert!(!confirm(1, Decision::default()).await?);
    fs::remove_file(directory("money.sqlite"))?;

    Ok(())
}

static MINUTES: AtomicU64 = AtomicU64::new(5);

fn asked() -> Application {
    let provider = CardToCardServiceProvider::new().settings_using(|mut config| async move {
        config.pay_for = Duration::from_secs(MINUTES.load(Ordering::SeqCst) * 60).into();
        config.pay_url = "https://shop.test/pay/{token}".into();

        Ok(config)
    });
    let app = configure_with(provider, |config| config.max_extra = 50).create();
    app.travel_to(app::noon());

    app
}

#[laravel::test(app = asked)]
async fn the_application_is_asked_for_the_settings_each_time(app: Application) -> laravel::Result<()> {
    let app = Arc::new(app);
    phone(&app, &["main"]).await;
    let payment = begin(250_000).await;
    assert_eq!(payment.redirect_url, format!("https://shop.test/pay/{}", payment.token));
    show(&app, &payment).await.assert_json_path("seconds_left", 300);
    MINUTES.store(7, Ordering::SeqCst);
    show(&app, &begin(250_000).await)
        .await
        .assert_json_path("seconds_left", 420);
    let config = settings().await?;
    assert_eq!((config.max_extra, config.reserve_for.as_secs()), (50, 900));
    assert_eq!(config.shop, laravel::config().app.name);

    Ok(())
}

macro_rules! refused {
    ($($test:ident($config:ident) $change:expr, $said:literal;)+) => {
        $(#[tokio::test]
        async fn $test() {
            let provider = CardToCardServiceProvider::new().settings_using(|mut $config| async move {
                $change;

                Ok($config)
            });
            let app = bare_with(provider).create();
            let error = app.scope(settings).await.unwrap_err();
            assert!(error.to_string().contains($said), "{error}");
        })+
    };
}

refused! {
    less_time_for_the_amount(config) config.reserve_for = Duration::from_secs(300).into(), "reserve_for";
    no_extra(config) config.max_extra = 0, "max_extra";
    a_page_without_the_token(config) config.pay_url = "https://shop.test/pay".into(), "pay_url";
    another_table(config) config.tables.cards = "other".into(), "with_config";
    another_connection(config) config.connection = Some("other".into()), "with_config";
}

#[tokio::test]
async fn a_wrong_configuration_does_not_start() {
    let app = bare_with(CardToCardServiceProvider::new())
        .with_config(|config, _| config.section_mut::<CardToCardConfig>().max_extra = 0)
        .create();
    let error = app.boot().await.map(drop).unwrap_err();
    assert!(format!("{error:?}").contains("max_extra"), "{error:?}");
}
