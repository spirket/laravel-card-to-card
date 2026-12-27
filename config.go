package cardtocard

import (
	"context"
	"errors"
	"slices"
	"strings"
	"time"

	"go.laravel.com/db"

	pardakht "github.com/spirket/laravel-pardakht"
)

// ConfirmedBy is who confirms a deposit that has the amount of a payment.
type ConfirmedBy string

const (
	// ByPhone confirms it by itself, and lets the shop do it in the app.
	ByPhone ConfirmedBy = "phone"
	// ByApplication leaves the decision to the application. The phone only
	// reports: [DepositMatched] tells the application, which calls [Confirm] or
	// [Reject].
	ByApplication ConfirmedBy = "application"
)

// Config has the settings. [New] changes the defaults once, and
// [CardToCard.SettingsUsing] changes them in each operation. Nothing is read
// from the environment.
type Config struct {
	// Shop is the name that the customer's JSON and the app have for this site.
	// It is the name of the application otherwise.
	Shop string
	// Logo is the address of the shop's logo, a square picture, better with
	// https.
	Logo string
	// PayURL is the page of the application where the customer pays, with
	// {token} in it, such as "https://shop.example/pay/{token}". It becomes the
	// payment's RedirectURL. An application that shows the payment in place, as
	// in an SPA, needs none.
	PayURL string
	// Confirm is who confirms a deposit, [ByPhone] otherwise.
	Confirm ConfirmedBy
	// PayFor is how long the customer has to pay, 10 minutes otherwise.
	PayFor time.Duration
	// ReserveFor is how long no other payment gets the same amount, 15 minutes
	// otherwise. The time after PayFor is for an SMS that comes late.
	ReserveFor time.Duration
	// MaxExtra is the most tomans that are added to an order to make its
	// amount unique, 999 otherwise. The least is one.
	MaxExtra int
	// ReviewAbove sends payments of this amount or more to a person. Zero
	// confirms all of them.
	ReviewAbove pardakht.Money
	// CheckBalance sends a deposit to a person when the balance in its SMS
	// doesn't follow from the SMS before it, which catches forged messages. It
	// is on otherwise.
	CheckBalance bool
	// PhoneTimeout is after how long without a word from the phone the gateway
	// stops taking payments, an hour otherwise. Android lets the app speak about
	// every 15 minutes.
	PhoneTimeout time.Duration
	// SMSPatterns are for a bank whose message the app can't read by itself:
	// regular expressions with the groups "amount" and, if the message has
	// them, "balance", "account", "unit", "payer_card", and "payer_name", such as
	// `variz (?<amount>\d+) (?<unit>rial|toman)`. Digits are Latin and without
	// separators when they are tried.
	SMSPatterns []string
	// Connection is the database connection of the tables, or empty for the
	// application's default. Only [New] can change it and Tables, because the
	// migrations need them too.
	Connection string
	// Tables are the names of the tables.
	Tables Tables
}

// Tables are the names of the tables, for the package and for the migrations
// that card-to-card:publish copies. On PostgreSQL a name can have a schema, such
// as payments.card_to_card_deposits.
type Tables struct {
	Payments, Deposits, Cards, Devices, Amounts, Options string
}

func defaults(app string) Config {
	return Config{
		Shop:         app,
		Confirm:      ByPhone,
		PayFor:       10 * time.Minute,
		ReserveFor:   15 * time.Minute,
		MaxExtra:     999,
		CheckBalance: true,
		PhoneTimeout: time.Hour,
		SMSPatterns:  []string{},
		Tables: Tables{
			Payments: "card_to_card_payments", Deposits: "card_to_card_deposits", Cards: "card_to_card_cards",
			Devices: "card_to_card_devices", Amounts: "card_to_card_amounts", Options: "card_to_card_options",
		},
	}
}

// check returns what is wrong, before a customer finds it.
func (c *Config) check() error {
	switch {
	case c.PayFor < time.Minute || c.ReserveFor < c.PayFor:
		return errors.New("card-to-card: ReserveFor must not be less than PayFor, which must be at least a minute")
	case c.MaxExtra < 1:
		return errors.New("card-to-card: MaxExtra must be at least 1")
	case c.PayURL != "" && !strings.Contains(c.PayURL, "{token}"):
		return errors.New("card-to-card: PayURL must have {token} in it")
	case c.Confirm != ByPhone && c.Confirm != ByApplication:
		return errors.New("card-to-card: Confirm must be ByPhone or ByApplication")
	case slices.Contains([]string{c.Tables.Payments, c.Tables.Deposits, c.Tables.Cards, c.Tables.Devices, c.Tables.Amounts, c.Tables.Options}, ""):
		return errors.New("card-to-card: each of the Tables needs a name")
	}
	if c.SMSPatterns == nil {
		c.SMSPatterns = []string{} // the app expects a list
	}

	return nil
}

// Settings returns the settings as they are now. The application is asked each
// time, so keep them only for one operation.
func Settings(ctx context.Context) (Config, error) {
	c := from(ctx)
	cfg := c.config
	if c.settings == nil {
		return cfg, nil
	}
	cfg.SMSPatterns = slices.Clone(cfg.SMSPatterns)
	if err := c.settings(ctx, &cfg); err != nil {
		return Config{}, err
	}
	if cfg.Connection != c.config.Connection || cfg.Tables != c.config.Tables {
		return Config{}, errors.New("card-to-card: only New can change Connection and Tables")
	}

	return cfg, cfg.check()
}

// within returns ctx on the connection of the tables, inside the transaction
// that ctx has there.
func within(ctx context.Context) context.Context {
	if connection := from(ctx).config.Connection; connection != "" {
		return db.Connection(ctx, connection)
	}

	return ctx
}

// table returns a query of one of the tables, on their connection.
func table(ctx context.Context, name func(Tables) string) *db.Query {
	query := db.Table(name(from(ctx).config.Tables))
	if from(ctx).config.Connection != "" {
		return query.On(db.From(within(ctx)))
	}

	return query
}

func paymentsTable(ctx context.Context) *db.Query {
	return table(ctx, func(t Tables) string { return t.Payments })
}

func depositsTable(ctx context.Context) *db.Query {
	return table(ctx, func(t Tables) string { return t.Deposits })
}

func cardsTable(ctx context.Context) *db.Query {
	return table(ctx, func(t Tables) string { return t.Cards })
}

func devicesTable(ctx context.Context) *db.Query {
	return table(ctx, func(t Tables) string { return t.Devices })
}

func amountsTable(ctx context.Context) *db.Query {
	return table(ctx, func(t Tables) string { return t.Amounts })
}

func optionsTable(ctx context.Context) *db.Query {
	return table(ctx, func(t Tables) string { return t.Options })
}
