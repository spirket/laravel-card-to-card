use std::fs;
use std::path::PathBuf;

use laravel::console::{Console, command};

use crate::config::{CardToCardConfig, Tables, fixed};

/// The migrations, by the names that they had when the package ran them itself, so that a database that has one doesn't
/// run it again.
const MIGRATIONS: [(&str, &str); 5] = [
    (
        "2026_12_27_000000_create_card_to_card_tables.rs",
        include_str!("../database/migrations/2026_12_27_000000_create_card_to_card_tables.rs"),
    ),
    (
        "2026_12_29_000000_create_card_to_card_cards_table.rs",
        include_str!("../database/migrations/2026_12_29_000000_create_card_to_card_cards_table.rs"),
    ),
    (
        "2026_12_30_000000_add_decisions_to_card_to_card_tables.rs",
        include_str!("../database/migrations/2026_12_30_000000_add_decisions_to_card_to_card_tables.rs"),
    ),
    (
        "2026_12_31_000000_add_indexes_to_card_to_card_payments.rs",
        include_str!("../database/migrations/2026_12_31_000000_add_indexes_to_card_to_card_payments.rs"),
    ),
    (
        "2026_12_31_000001_add_iphones_to_card_to_card_devices.rs",
        include_str!("../database/migrations/2026_12_31_000001_add_iphones_to_card_to_card_devices.rs"),
    ),
];

macro_rules! samples {
    ($directory:literal: $($file:literal),+ $(,)?) => {
        &[$(($file, include_bytes!(concat!("../resources/samples/", $directory, "/", $file)) as &[u8])),+]
    };
}

/// Pages that an application can start from. They only ask the JSON API, and the package itself uses none of them.
const VIEWS: &[(&str, &[u8])] = samples!("views": "pay.html", "cards.html", "phones.html", "deposits.html");
const PUBLIC: &[(&str, &[u8])] = samples!(
    "public":
    "api.js",
    "cards.js",
    "deposits.js",
    "fonts/OFL.txt",
    "fonts/lalezar.woff2",
    "fonts/vazirmatn.woff2",
    "pay.css",
    "pay.js",
    "phones.js",
    "style.css",
);

/// Copy the migrations or the sample pages into the application.
#[command("card-to-card:publish")]
pub async fn publish(
    /// What to copy: migrations or views.
    #[arg(value_parser = ["migrations", "views"])]
    what: String,
    /// Write over the files that are there.
    #[arg(long)]
    force: bool,
    console: &mut Console,
) -> laravel::Result<()> {
    let config = laravel::config();
    let app = &config.app;
    if what == "migrations" {
        let settings = fixed();
        for (name, source) in MIGRATIONS {
            let target = app.base_path.join("database/migrations").join(name);
            copy(console, target, named(source, &settings).as_bytes(), force)?;
        }

        return Ok(());
    }
    for (name, content) in VIEWS {
        copy(
            console,
            app.resource_path("views/vendor/card-to-card").join(name),
            content,
            force,
        )?;
    }
    for (name, content) in PUBLIC {
        copy(
            console,
            app.public_path("vendor/card-to-card").join(name),
            content,
            force,
        )?;
    }

    Ok(())
}

fn copy(console: &mut Console, target: PathBuf, content: &[u8], force: bool) -> laravel::Result<()> {
    if target.exists() && !force {
        console.warn(format!("`{}` already exists.", target.display()));

        return Ok(());
    }
    if let Some(directory) = target.parent() {
        fs::create_dir_all(directory)?;
    }
    fs::write(&target, content)?;
    console.success(format!("Copied to `{}`.", target.display()));

    Ok(())
}

/// The source of a migration with the names and the connection of the settings.
fn named(source: &str, config: &CardToCardConfig) -> String {
    let usual = Tables::default();
    let own = &config.tables;
    let mut source = source.to_owned();
    for (from, to) in [
        (&usual.payments, &own.payments),
        (&usual.deposits, &own.deposits),
        (&usual.cards, &own.cards),
        (&usual.devices, &own.devices),
        (&usual.amounts, &own.amounts),
        (&usual.options, &own.options),
    ] {
        source = source.replace(&format!("{from:?}"), &format!("{to:?}"));
    }
    match &config.connection {
        Some(connection) => source
            .replace("use laravel::db::Transaction;", "use laravel::db::{self, Transaction};")
            .replace("migrate(tx:", "migrate(_:")
            .replace(
                "tx.schema()",
                &format!("db::connection({connection:?})?\n        .schema()"),
            ),
        None => source,
    }
}

#[cfg(test)]
mod tests {
    use super::*;

    #[test]
    fn a_migration_has_the_names_and_the_connection_of_the_settings() {
        let mut config = CardToCardConfig::default();
        assert_eq!(named(MIGRATIONS[2].1, &config), MIGRATIONS[2].1);
        config.tables.payments = "shop_payments".into();
        config.connection = Some("money".into());
        let source = named(MIGRATIONS[2].1, &config);
        for part in [
            r#""shop_payments""#,
            r#""card_to_card_deposits""#,
            r#"db::connection("money")?"#,
            "use laravel::db::{self,",
        ] {
            assert!(source.contains(part), "{part} isn't in {source}");
        }
        assert!(!source.contains("tx"));
    }
}
