use laravel::db::Transaction;

/// An iPhone has a secret key, of which only the hash is here, and what it needs to know a forged or repeated SMS by.
pub async fn migrate(tx: &mut Transaction<'_>) -> laravel::Result<()> {
    tx.schema()
        .alter("card_to_card_devices", |table| {
            table.string("key_hash").nullable().unique();
            table.text("heard").nullable();
        })
        .await
}
