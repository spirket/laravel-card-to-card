// Package migrations has the tables of card-to-card, for the command
// card-to-card:publish, which copies them into an application. Nothing here
// runs by itself.
package migrations

import (
	"embed"

	"go.laravel.com/db"
)

// Sources are the files that an application gets.
//
//go:embed 2026_*.go
var Sources embed.FS

// All are the migrations, by the names that they had when the package ran them
// itself, so that a database that has one doesn't run it again.
var All = []db.Migration{
	{Name: "2026_12_27_000000_create_card_to_card_tables", Run: createCardToCardTables},
	{Name: "2026_12_29_000000_create_card_to_card_cards_table", Run: createCardToCardCardsTable},
	{Name: "2026_12_30_000000_add_decisions_to_card_to_card_tables", Run: addDecisionsToCardToCardTables},
	{Name: "2026_12_31_000000_add_indexes_to_card_to_card_payments", Run: addIndexesToCardToCardPayments},
	{Name: "2026_12_31_000001_add_iphones_to_card_to_card_devices", Run: addIPhonesToCardToCardDevices},
}
