package migrations

import (
	"context"

	"go.laravel.com/schema"
)

// An iPhone has a secret key, of which only the hash is here, and what it needs
// to know a forged or repeated SMS by.
func addIPhonesToCardToCardDevices(ctx context.Context) error {
	return schema.Alter(ctx, "card_to_card_devices", func(table *schema.Blueprint) {
		table.String("key_hash").Nullable().Unique()
		table.Text("heard").Nullable()
	})
}
