package cardtocard

import (
	"context"
	"net/url"
	"strconv"
	"strings"
	"time"

	laravel "go.laravel.com"
	"go.laravel.com/config"
	"go.laravel.com/date"

	pardakht "github.com/spirket/laravel-pardakht"
)

// name is the gateway's name, and also the namespace of the routes and the
// published files.
const name = "card-to-card"

// CardToCard is the package, and the gateway "card-to-card" of
// laravel-pardakht.
type CardToCard struct {
	change   []func(*Config)
	settings func(ctx context.Context, cfg *Config) error
	config   Config
}

// New returns the package. Each function changes the defaults of the settings,
// once.
func New(change ...func(*Config)) *CardToCard { return &CardToCard{change: change} }

// SettingsUsing gives the package the settings of the application, for example
// from its database. It is called in each operation with the settings of [New],
// and nothing of it is kept, so a change works without a restart:
//
//	cards := cardtocard.New().SettingsUsing(func(ctx context.Context, cfg *cardtocard.Config) error {
//		shop, err := model.First[models.ShopSettings](ctx)
//		if err == nil {
//			cfg.PayFor = time.Duration(shop.Minutes) * time.Minute
//		}
//
//		return err
//	})
func (c *CardToCard) SettingsUsing(settings func(ctx context.Context, cfg *Config) error) *CardToCard {
	c.settings = settings

	return c
}

func from(ctx context.Context) *CardToCard { return laravel.ServicesOf[*CardToCard](ctx) }

// Register adds the service and the commands to an application. It adds no
// route, page, or table: the application adds the routes with [PhoneRoutes],
// [PaymentRoutes], and [Routes], and copies the rest with
// card-to-card:publish.
func (c *CardToCard) Register(app *laravel.Registrar) error {
	c.config = defaults(app.Config().App.Name)
	for _, change := range c.change {
		change(&c.config)
	}
	if err := c.config.check(); err != nil {
		return err
	}
	app.Services(c)
	app.Commands(&pairCommand{}, &phonesCommand{}, &publishCommand{})

	return nil
}

// Info returns the gateway's name.
func (c *CardToCard) Info() pardakht.Info {
	return pardakht.Info{Name: name, Title: "کارت به کارت", Kind: pardakht.Bank, Toman: true}
}

// Configure reads nothing, because the settings come from [New] and
// [CardToCard.SettingsUsing].
func (c *CardToCard) Configure(*config.Env) error { return nil }

// Eligible leaves the gateway out of a checkout page while no phone is
// connected.
func (c *CardToCard) Eligible(ctx context.Context, _ pardakht.Money) (pardakht.Eligibility, error) {
	ready, err := Ready(ctx)

	return pardakht.Eligibility{Eligible: ready}, err
}

// Start gives the payment an amount of its own.
func (c *CardToCard) Start(ctx context.Context, order pardakht.Order) (pardakht.Payment, error) {
	cfg, err := Settings(ctx)
	if err != nil {
		return pardakht.Payment{}, err
	}
	row, err := reserve(ctx, cfg, order)
	if err != nil {
		return pardakht.Payment{}, err
	}

	return pardakht.Payment{
		Token: row.Token,
		Meta:  map[string]string{"payable": strconv.FormatInt(row.Payable, 10), "expires_at": strconv.FormatInt(row.ExpiresAt, 10)},
		// An application that shows the payment in place has no page for it.
		RedirectURL: strings.ReplaceAll(cfg.PayURL, "{token}", row.Token),
	}, nil
}

// Verify tells whether the money came.
func (c *CardToCard) Verify(ctx context.Context, payment pardakht.Payment, callback url.Values) (pardakht.Payment, error) {
	if token := callback.Get(name); token != "" && token != payment.Token {
		return payment, pardakht.Fail(pardakht.CallbackMismatch, "", "the callback has another token")
	}

	return check(ctx, payment)
}

func now(ctx context.Context) int64 { return date.Now(ctx).Unix() }

func seconds(d time.Duration) int64 { return int64(d / time.Second) }
