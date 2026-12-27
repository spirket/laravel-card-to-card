use laravel::db::Transaction;

/// The last payments that the app shows, and a payment by the application's ID, without a read of the whole table.
pub async fn migrate(tx: &mut Transaction<'_>) -> laravel::Result<()> {
    tx.schema()
        .alter("card_to_card_payments", |table| {
            table.index(["status", "paid_at"]);
            table.index(["payment_id"]);
        })
        .await
}
