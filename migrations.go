package cardtocard

import (
	"context"

	"go.laravel.com/db"
	"go.laravel.com/schema"
)

// The times that decide about money are Unix seconds, so no time zone can move
// them.
var migrations = []db.Migration{{Name: "2026_12_27_000000_create_card_to_card_tables", Run: func(ctx context.Context) error {
	if err := schema.Create(ctx, "card_to_card_payments", func(table *schema.Blueprint) {
		table.ID()
		table.String("token").Unique()
		table.String("payment_id")
		table.String("gateway")
		table.String("card") // the one that the money came to
		table.Text("cards")  // those that the customer was shown
		table.BigInteger("amount")
		table.BigInteger("payable")
		table.Text("callback_url")
		table.String("status")
		table.BigInteger("started_at")
		table.BigInteger("expires_at")
		table.BigInteger("reserved_until")
		table.BigInteger("claimed_at").Nullable()
		table.BigInteger("paid_at").Nullable()
		table.Timestamps()
		table.Unique("gateway", "payment_id")
		table.Index("payable", "reserved_until")
		table.Index("status", "started_at")
	}); err != nil {
		return err
	}
	// Its unique amounts are what keeps two payments from one amount.
	if err := schema.Create(ctx, "card_to_card_amounts", func(table *schema.Blueprint) {
		table.ID()
		table.BigInteger("payable").Unique()
		table.BigInteger("reserved_until")
	}); err != nil {
		return err
	}
	if err := schema.Create(ctx, "card_to_card_devices", func(table *schema.Blueprint) {
		table.ID()
		table.String("name")
		table.String("code_hash").Nullable().Unique()
		table.BigInteger("code_expires_at").Nullable()
		table.Text("public_key").Nullable()
		table.Text("cards")
		table.BigInteger("last_seen_at").Nullable()
		table.BigInteger("revoked_at").Nullable()
		table.Timestamps()
	}); err != nil {
		return err
	}
	if err := schema.Create(ctx, "card_to_card_deposits", func(table *schema.Blueprint) {
		table.ID()
		table.BigInteger("device_id")
		table.String("sms_id").Unique()
		table.String("card")
		table.String("sender")
		table.BigInteger("amount")
		table.Boolean("balance_follows").Nullable()
		table.String("status")
		table.BigInteger("card_to_card_payment_id").Nullable().Index()
		table.BigInteger("received_at")
		table.Timestamps()
		table.Index("status", "received_at")
	}); err != nil {
		return err
	}

	// What the shop changes in the app, and not in the settings.
	return schema.Create(ctx, "card_to_card_options", func(table *schema.Blueprint) {
		table.ID()
		table.String("name").Unique()
		table.String("value")
	})
}}, {Name: "2026_12_29_000000_create_card_to_card_cards_table", Run: func(ctx context.Context) error {
	// The cards that the manager added. A removed one stays, because a deposit
	// to it may still come.
	return schema.Create(ctx, "card_to_card_cards", func(table *schema.Blueprint) {
		table.ID()
		table.String("number").Unique()
		table.String("holder")
		table.String("bank")
		table.String("account")
		table.String("sheba")
		table.BigInteger("removed_at").Nullable()
		table.Timestamps()
	})
}}}
