package cardtocard

import (
	"context"
	"embed"
	"html/template"
	"io/fs"
	"net/url"
	"strconv"
	"strings"
	"time"

	laravel "go.laravel.com"
	"go.laravel.com/config"
	"go.laravel.com/date"
	"go.laravel.com/middleware"
	"go.laravel.com/routing"
	"go.laravel.com/urls"

	pardakht "github.com/spirket/laravel-pardakht"
)

// name is the gateway's name, and also the namespace of the routes and views.
const name = "card-to-card"

//go:embed views
var views embed.FS

//go:embed resources
var resources embed.FS

// CardToCard is the package, and the gateway "card-to-card" of
// laravel-pardakht.
type CardToCard struct {
	change []func(*Config)
	config Config
}

// New returns the package. Each function changes the settings after they are
// read from the environment.
func New(change ...func(*Config)) *CardToCard { return &CardToCard{change: change} }

func from(ctx context.Context) *CardToCard { return laravel.ServicesOf[*CardToCard](ctx) }

// Register adds the pages, the tables, and the commands to an application.
func (c *CardToCard) Register(app *laravel.Registrar) error {
	if err := c.Configure(app.Env()); err != nil {
		return err
	}
	files, err := fs.Sub(views, "views")
	if err != nil {
		return err
	}
	app.Services(c)
	app.Migrations(migrations...)
	app.Views(name, files)
	app.ViewFuncs(func(context.Context) template.FuncMap {
		return template.FuncMap{"cardToCardStyle": style, "cardToCardScript": script}
	})
	app.Commands(&pairCommand{}, &phonesCommand{})
	// Without the session: the page is opened by its long token, and the app
	// signs its requests.
	app.Bare(func(route *routing.Router, _ *config.Config) {
		route = route.Prefix("/" + strings.Trim(c.config.Path, "/")).Name(name + ".")
		route.Get("/", home).Name("home")
		route.Get("/fonts/{font}", font).Name("font").Where("font", routing.In("lalezar.woff2", "vazirmatn.woff2"))
		route.Get("/pay/{token}", showPayment).Name("pay")
		route.Get("/pay/{token}/status", paymentState).Name("status")
		route.Post("/pay/{token}/claim", claimPayment).Name("claim")
		route.Post("/app/pair", pairPhone).Middleware(middleware.ThrottlePerMinute(10).WithBucket("card-to-card-pair"))
		route.Post("/app/{action}", answerPhone).
			Where("action", routing.In("sync", "deposits", "settle", "inbox", "confirm", "dismiss", "automatic", "leave"))
	})

	return nil
}

// Info returns the gateway's name.
func (c *CardToCard) Info() pardakht.Info {
	return pardakht.Info{Name: name, Title: "کارت به کارت", Kind: pardakht.Bank, Toman: true}
}

// Configure reads the settings.
func (c *CardToCard) Configure(env *config.Env) (err error) {
	c.config, err = readConfig(env, c.change)

	return err
}

// Eligible leaves the gateway out of a checkout page while no phone is
// connected.
func (c *CardToCard) Eligible(ctx context.Context, _ pardakht.Money) (pardakht.Eligibility, error) {
	ready, err := Ready(ctx)

	return pardakht.Eligibility{Eligible: ready}, err
}

// Start gives the payment an amount of its own.
func (c *CardToCard) Start(ctx context.Context, order pardakht.Order) (pardakht.Payment, error) {
	row, err := reserve(ctx, order)
	if err != nil {
		return pardakht.Payment{}, err
	}
	page, err := urls.Route(ctx, name+".pay", "token", row.Token)
	if err != nil {
		return pardakht.Payment{}, err
	}

	return pardakht.Payment{
		Token:       row.Token,
		Meta:        map[string]string{"payable": strconv.FormatInt(row.Payable, 10), "expires_at": strconv.FormatInt(row.ExpiresAt, 10)},
		RedirectURL: page,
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

// style and script return what the pages of the three languages share.
func style(page string) template.CSS { return template.CSS(resource(page + ".css")) }

func script(page string) template.JS { return template.JS(resource(page + ".js")) }

func resource(path string) []byte {
	content, err := resources.ReadFile("resources/" + path)
	if err != nil {
		panic(err) // the file is in the binary
	}

	return content
}
