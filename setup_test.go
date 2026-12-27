package cardtocard_test

import (
	"context"
	"os"
	"path/filepath"
	"strings"
	"testing"
	"time"

	laravel "go.laravel.com"
	"go.laravel.com/config"
	"go.laravel.com/db"
	"go.laravel.com/db/sqlite"
	"go.laravel.com/laraveltest"
	"go.laravel.com/routing"
	"go.laravel.com/schema"

	cardtocard "github.com/spirket/laravel-card-to-card"
	"github.com/spirket/laravel-card-to-card/database/migrations"
	pardakht "github.com/spirket/laravel-pardakht"
)

// bare is an application that has only installed the package.
func bare(t *testing.T, cards *cardtocard.CardToCard, vars map[string]string, own ...db.Migration) *laraveltest.Client {
	t.Helper()
	all := map[string]string{"DATABASE_URL": "sqlite://:memory:", "APP_URL": "http://localhost"}
	for key, value := range vars {
		all[key] = value
	}

	return laraveltest.New(t, laravel.Options{
		Packages: []laravel.Package{pardakht.New(cards), cards}, Drivers: []db.Driver{sqlite.Driver}, Migrations: own,
	}, laraveltest.RefreshDatabase, laraveltest.Env(all))
}

func TestNothingIsLoadedByItself(t *testing.T) {
	app := bare(t, cardtocard.New(), nil)
	exists, err := schema.HasTable(app.Context(), "card_to_card_payments")
	want(t, exists, false)
	want(t, err, nil)
	app.Get("/card-to-card").AssertNotFound()

	_, err = cardtocard.Pair(app.Context(), "test")
	if err == nil || !strings.Contains(err.Error(), "PhoneRoutes") {
		t.Errorf("got %v", err)
	}
}

func TestTheFilesArePublished(t *testing.T) {
	dir := t.TempDir()
	cards := cardtocard.New(func(cfg *cardtocard.Config) {
		cfg.Tables.Payments, cfg.Connection = "shop_payments", "money"
	})
	app := bare(t, cards, map[string]string{"APP_BASE_PATH": dir})
	app.Command("card-to-card:publish migrations").AssertSuccessful().
		AssertOutputContains(`{Name: "2026_12_27_000000_create_card_to_card_tables", Run: createCardToCardTables},`)
	app.Command("card-to-card:publish views").AssertSuccessful()
	app.Command("card-to-card:publish other").AssertFailed()

	read := func(parts ...string) string {
		t.Helper()
		content, err := os.ReadFile(filepath.Join(append([]string{dir}, parts...)...))
		if err != nil {
			t.Fatal(err)
		}

		return string(content)
	}
	source := read("database", "migrations", "2026_12_30_000000_add_decisions_to_card_to_card_tables.go")
	has(t, source, "package migrations", `"shop_payments"`, `"card_to_card_deposits"`, `ctx = db.Connection(ctx, "money")`, `"go.laravel.com/db"`)
	for _, page := range []string{"pay", "cards", "phones", "deposits"} {
		has(t, read("resources", "views", "card-to-card", page+".html"), "</html>")
	}

	// What the application changed stays, unless it says otherwise.
	mine := filepath.Join(dir, "public", "vendor", "card-to-card", "pay.js")
	has(t, read("public", "vendor", "card-to-card", "pay.js"), "payable")
	if err := os.WriteFile(mine, []byte("mine"), 0o600); err != nil {
		t.Fatal(err)
	}
	app.Command("card-to-card:publish views").AssertSuccessful()
	want(t, read("public", "vendor", "card-to-card", "pay.js"), "mine")
	app.Command("card-to-card:publish views --force").AssertSuccessful()
	has(t, read("public", "vendor", "card-to-card", "pay.js"), "payable")

	shop := laraveltest.New(t, laravel.Options{
		Drivers: []db.Driver{sqlite.Driver},
		Views:   os.DirFS(filepath.Join(dir, "resources", "views")),
		Routes: laravel.Routes{Web: func(route *routing.Router, _ *config.Config) {
			route.View("/pay/{token}", "card-to-card.pay", nil)
		}},
	}, laraveltest.Env(map[string]string{"DATABASE_URL": "sqlite://:memory:", "APP_URL": "http://localhost", "APP_BASE_PATH": dir}))
	shop.Get("/pay/abc").AssertOK().AssertSee("پرداخت کارت به کارت")
}

func TestTheTablesHaveTheNamesAndTheConnectionOfTheSettings(t *testing.T) {
	cards := cardtocard.New(func(cfg *cardtocard.Config) {
		cfg.Connection = "money"
		cfg.Tables.Cards = "shop_cards"
	})
	cfg := config.FromEnv(config.NewEnv(map[string]string{
		"APP_ENV": "testing", "APP_KEY": "base64:YWFhYWFhYWFhYWFhYWFhYWFhYWFhYWFhYWFhYWFhYWE=", "CACHE_STORE": "memory",
	}))
	cfg.Database.Default = "main"
	cfg.Database.Connections = map[string]config.Connection{
		"main": {URL: "sqlite://:memory:"}, "money": {URL: "sqlite://" + filepath.Join(t.TempDir(), "money.sqlite")},
	}
	app := laraveltest.New(t, laravel.Options{
		Packages: []laravel.Package{pardakht.New(cards), cards}, Drivers: []db.Driver{sqlite.Driver}, Config: cfg,
	}, laraveltest.RefreshDatabase)
	money := db.Connection(app.Context(), "money")
	for _, migration := range migrations.All {
		if err := migration.Run(money); err != nil {
			t.Fatal(err)
		}
	}
	if err := schema.Rename(money, "card_to_card_cards", "shop_cards"); err != nil {
		t.Fatal(err)
	}
	card, err := cardtocard.AddCard(app.Context(), cardtocard.Card{Number: pasargad, Holder: "سارا"})
	want(t, err, nil)
	stored, err := db.Table("shop_cards").Where("id", "=", card.ID).Exists(money)
	want(t, stored, true)
	want(t, err, nil)
	list, err := cardtocard.Deposits(app.Context(), "")
	want(t, len(list), 0)
	want(t, err, nil)
	done, err := cardtocard.Confirm(app.Context(), 1, cardtocard.Decision{})
	want(t, done, false)
	want(t, err, nil)
}

func TestTheApplicationIsAskedForTheSettingsEachTime(t *testing.T) {
	minutes := time.Duration(5)
	s := siteOf(t, cardtocard.New(func(cfg *cardtocard.Config) { cfg.MaxExtra = 50 }).SettingsUsing(func(_ context.Context, cfg *cardtocard.Config) error {
		cfg.PayFor, cfg.PayURL = minutes*time.Minute, "https://shop.test/pay/{token}"

		return nil
	}))
	s.phone()
	payment := s.start(250_000)
	want(t, payment.RedirectURL, "https://shop.test/pay/"+payment.Token)
	s.show(payment).AssertJSONPath("seconds_left", 300)
	minutes = 7
	s.show(s.start(250_000)).AssertJSONPath("seconds_left", 420)
	cfg, err := cardtocard.Settings(s.Context())
	want(t, err, nil)
	want(t, cfg.MaxExtra, 50)
	want(t, cfg.ReserveFor, 15*time.Minute)
	want(t, cfg.Shop, "Laravel")
}

func TestWrongSettingsAreRefused(t *testing.T) {
	for said, wrong := range map[string]func(*cardtocard.Config){
		"ReserveFor":     func(cfg *cardtocard.Config) { cfg.ReserveFor = 5 * time.Minute },
		"MaxExtra":       func(cfg *cardtocard.Config) { cfg.MaxExtra = 0 },
		"PayURL":         func(cfg *cardtocard.Config) { cfg.PayURL = "https://shop.test/pay" },
		"Confirm":        func(cfg *cardtocard.Config) { cfg.Confirm = "app" },
		"only New":       func(cfg *cardtocard.Config) { cfg.Tables.Cards = "other" },
		"New can change": func(cfg *cardtocard.Config) { cfg.Connection = "other" },
	} {
		app := bare(t, cardtocard.New().SettingsUsing(func(_ context.Context, cfg *cardtocard.Config) error {
			wrong(cfg)

			return nil
		}), nil)
		if _, err := cardtocard.Settings(app.Context()); err == nil || !strings.Contains(err.Error(), said) {
			t.Errorf("%q: got %v", said, err)
		}
	}

	cards := cardtocard.New(func(cfg *cardtocard.Config) { cfg.MaxExtra = 0 })
	_, err := laravel.New(laravel.Options{
		Env: config.NewEnv(map[string]string{
			"APP_KEY": "base64:YWFhYWFhYWFhYWFhYWFhYWFhYWFhYWFhYWFhYWFhYWE=", "DATABASE_URL": "sqlite://:memory:",
		}),
		Packages: []laravel.Package{pardakht.New(cards), cards}, Drivers: []db.Driver{sqlite.Driver},
	})
	if err == nil || !strings.Contains(err.Error(), "MaxExtra") {
		t.Errorf("got %v", err)
	}
}
