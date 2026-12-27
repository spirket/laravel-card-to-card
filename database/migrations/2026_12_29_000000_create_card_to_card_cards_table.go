package migrations

import (
	"context"

	"go.laravel.com/schema"
)

// The cards that the manager added. A removed one stays, because a deposit to it
// may still come.
func createCardToCardCardsTable(ctx context.Context) error {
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
}
