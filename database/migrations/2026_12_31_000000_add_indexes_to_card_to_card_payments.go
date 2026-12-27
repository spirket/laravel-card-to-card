package migrations

import (
	"context"

	"go.laravel.com/schema"
)

// The last payments that the app shows, and a payment by the application's ID,
// without a read of the whole table.
func addIndexesToCardToCardPayments(ctx context.Context) error {
	return schema.Alter(ctx, "card_to_card_payments", func(table *schema.Blueprint) {
		table.Index("status", "paid_at")
		table.Index("payment_id")
	})
}
