use laravel::db::Transaction;

/// The times that decide about money are Unix seconds, so no time zone can move them.
pub async fn migrate(tx: &mut Transaction<'_>) -> laravel::Result<()> {
    tx.schema()
        .create("card_to_card_payments", |table| {
            table.id();
            table.string("token").unique();
            table.string("payment_id");
            table.string("gateway");
            table.string("card"); // the one that the money came to
            table.text("cards"); // those that the customer was shown
            table.big_integer("amount");
            table.big_integer("payable");
            table.text("callback_url");
            table.string("status");
            table.big_integer("started_at");
            table.big_integer("expires_at");
            table.big_integer("reserved_until");
            table.big_integer("claimed_at").nullable();
            table.big_integer("paid_at").nullable();
            table.timestamps();
            table.unique(["gateway", "payment_id"]);
            table.index(["payable", "reserved_until"]);
            table.index(["status", "started_at"]);
        })
        .await?;
    // Its unique amounts are what keeps two payments from one amount.
    tx.schema()
        .create("card_to_card_amounts", |table| {
            table.id();
            table.big_integer("payable").unique();
            table.big_integer("reserved_until");
        })
        .await?;
    tx.schema()
        .create("card_to_card_devices", |table| {
            table.id();
            table.string("name");
            table.string("code_hash").nullable().unique();
            table.big_integer("code_expires_at").nullable();
            table.text("public_key").nullable();
            table.text("cards");
            table.big_integer("last_seen_at").nullable();
            table.big_integer("revoked_at").nullable();
            table.timestamps();
        })
        .await?;
    tx.schema()
        .create("card_to_card_deposits", |table| {
            table.id();
            table.big_integer("device_id");
            table.string("sms_id").unique();
            table.string("card");
            table.string("sender");
            table.big_integer("amount");
            table.boolean("balance_follows").nullable();
            table.string("status");
            table.big_integer("card_to_card_payment_id").nullable().index();
            table.big_integer("received_at");
            table.timestamps();
            table.index(["status", "received_at"]);
        })
        .await?;

    // What the shop changes in the app, and not in the settings.
    tx.schema()
        .create("card_to_card_options", |table| {
            table.id();
            table.string("name").unique();
            table.string("value");
        })
        .await
}
