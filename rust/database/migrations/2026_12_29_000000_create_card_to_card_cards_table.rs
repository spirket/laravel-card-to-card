use laravel::db::Transaction;

/// The cards that the manager added. A removed one stays, because a deposit to it may still come.
pub async fn migrate(tx: &mut Transaction<'_>) -> laravel::Result<()> {
    tx.schema()
        .create("card_to_card_cards", |table| {
            table.id();
            table.string("number").unique();
            table.string("holder");
            table.string("bank");
            table.string("account");
            table.string("sheba");
            table.big_integer("removed_at").nullable();
            table.timestamps();
        })
        .await
}
