package migrations

import (
	"context"

	"go.laravel.com/schema"
)

// Who paid, when the bank's SMS says it, and who decided about the deposit.
func addDecisionsToCardToCardTables(ctx context.Context) error {
	if err := schema.Alter(ctx, "card_to_card_deposits", func(table *schema.Blueprint) {
		table.String("payer_card").Nullable()
		table.String("payer_name").Nullable()
		table.String("decided_by").Nullable()
		table.BigInteger("decided_at").Nullable()
		table.Text("reason").Nullable()
	}); err != nil {
		return err
	}

	return schema.Alter(ctx, "card_to_card_payments", func(table *schema.Blueprint) {
		table.String("decided_by").Nullable()
	})
}
