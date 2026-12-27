use laravel::db::Transaction;

/// Who paid, when the bank's SMS says it, and who decided about the deposit.
pub async fn migrate(tx: &mut Transaction<'_>) -> laravel::Result<()> {
    tx.schema()
        .alter("card_to_card_deposits", |table| {
            table.string("payer_card").nullable();
            table.string("payer_name").nullable();
            table.string("decided_by").nullable();
            table.big_integer("decided_at").nullable();
            table.text("reason").nullable();
        })
        .await?;

    tx.schema()
        .alter("card_to_card_payments", |table| {
            table.string("decided_by").nullable();
        })
        .await
}
