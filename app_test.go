package cardtocard_test

import (
	"context"
	"crypto/ecdsa"
	"crypto/elliptic"
	"crypto/rand"
	"crypto/sha256"
	"crypto/x509"
	"encoding/base64"
	"encoding/hex"
	"encoding/json"
	"errors"
	"fmt"
	"net/url"
	"os"
	"strconv"
	"strings"
	"testing"
	"time"

	laravel "go.laravel.com"
	"go.laravel.com/auth"
	"go.laravel.com/config"
	"go.laravel.com/date"
	"go.laravel.com/db"
	"go.laravel.com/db/mysql"
	"go.laravel.com/db/postgres"
	"go.laravel.com/db/sqlite"
	"go.laravel.com/laraveltest"
	"go.laravel.com/routing"
	"go.laravel.com/webtest"

	cardtocard "github.com/spirket/laravel-card-to-card"
	"github.com/spirket/laravel-card-to-card/database/migrations"
	pardakht "github.com/spirket/laravel-pardakht"
)

var noon = time.Date(2026, 12, 27, 12, 0, 0, 0, time.UTC)

// site is an application with the package, whose clock stands still.
type site struct {
	*laraveltest.Client
	t *testing.T
	// The IDs of the two cards that every test starts with.
	main, second string
}

func newSite(t *testing.T, change func(*cardtocard.Config), listeners ...laravel.Listener) *site {
	t.Helper()
	if change == nil {
		change = func(*cardtocard.Config) {}
	}

	return siteOf(t, cardtocard.New(change), listeners...)
}

func siteOf(t *testing.T, cards *cardtocard.CardToCard, listeners ...laravel.Listener) *site {
	t.Helper()

	return listeningSite(t, cards, nil, listeners...)
}

// listeningSite is a site that tells of each query.
func listeningSite(t *testing.T, cards *cardtocard.CardToCard, queries func(context.Context, db.ExecutedQuery), listeners ...laravel.Listener) *site {
	t.Helper()
	address := "sqlite://:memory:"
	if set := os.Getenv("CARD_TO_CARD_TEST_DATABASE_URL"); set != "" {
		address = set
	}
	client := laraveltest.New(t, laravel.Options{
		Packages:   []laravel.Package{pardakht.New(cards), cards},
		Drivers:    []db.Driver{sqlite.Driver, postgres.Driver, mysql.Driver},
		Listeners:  listeners,
		Migrations: migrations.All,

		QueryListener: queries,
		Middleware: func(m *laravel.Middleware, _ *config.Config) {
			m.Web.Append(auth.Session[manager]{})
		},
		Routes: laravel.Routes{
			Bare: func(route *routing.Router, _ *config.Config) {
				cardtocard.PhoneRoutes(route.Prefix("/card-to-card"))
				cardtocard.PaymentRoutes(route)
			},
			Web: func(route *routing.Router, _ *config.Config) {
				cardtocard.Routes(route.Prefix("/admin"))
			},
		},
	}, laraveltest.RefreshDatabase, laraveltest.Env(map[string]string{"DATABASE_URL": address, "APP_URL": "http://localhost"}))
	client.TravelTo(noon)

	s := &site{Client: client, t: t}
	s.main = s.add(cardtocard.Card{Number: "6037-9912-3456-7893", Holder: "سارا احمدی", Bank: "ملی"})
	s.second = s.add(cardtocard.Card{Number: "6104331234567890", Holder: "سارا احمدی", Bank: "ملت"})

	return s
}

// phone is a connected phone with its key.
type phone struct {
	*site
	id  int64
	key *ecdsa.PrivateKey
}

func newKey(t *testing.T, curve elliptic.Curve) (*ecdsa.PrivateKey, string) {
	t.Helper()
	key, err := ecdsa.GenerateKey(curve, rand.Reader)
	if err != nil {
		t.Fatal(err)
	}
	der, err := x509.MarshalPKIXPublicKey(&key.PublicKey)
	if err != nil {
		t.Fatal(err)
	}

	return key, base64.StdEncoding.EncodeToString(der)
}

func (s *site) code() string {
	s.t.Helper()
	link, err := cardtocard.Pair(s.Context(), "test")
	if err != nil {
		s.t.Fatal(err)
	}

	return link.Code
}

// phone pairs a phone that gets the SMS of the cards.
func (s *site) phone(cards ...string) phone {
	s.t.Helper()
	if cards == nil {
		cards = []string{s.main}
	}
	key, public := newKey(s.t, elliptic.P256())
	id := s.PostJSON("/card-to-card/app/pair", map[string]string{"code": s.code(), "public_key": public}).AssertOK().JSON[struct {
		Device int64 `json:"device"`
	}]().Device
	p := phone{s, id, key}
	p.ask("sync", map[string]any{"cards": cards}).AssertOK()

	return p
}

func (p phone) ask(action string, body map[string]any) *webtest.Response {
	return p.askAs(action, action, body, date.Now(p.Context()).Unix())
}

// askAs sends a request to action that was signed for another one.
func (p phone) askAs(action, signed string, body map[string]any, at int64) *webtest.Response {
	p.t.Helper()
	if body == nil {
		body = map[string]any{}
	}
	content, err := json.Marshal(body)
	if err != nil {
		p.t.Fatal(err)
	}
	sum := sha256.Sum256(content)
	digest := sha256.Sum256(fmt.Appendf(nil, "%s\n%d\n%s", signed, at, hex.EncodeToString(sum[:])))
	signature, err := ecdsa.SignASN1(rand.Reader, p.key, digest[:])
	if err != nil {
		p.t.Fatal(err)
	}

	return p.WithHeader("X-Card-To-Card-Device", strconv.FormatInt(p.id, 10)).
		WithHeader("X-Card-To-Card-Time", strconv.FormatInt(at, 10)).
		WithHeader("X-Card-To-Card-Signature", base64.StdEncoding.EncodeToString(signature)).
		PostBody("/card-to-card/app/"+action, "application/json", content)
}

// deposit tells the site about one deposit, and returns what became of it.
func (p phone) deposit(rials int64, with map[string]any) string {
	p.t.Helper()
	body := map[string]any{
		"sms_id": smsID(rand.Text()), "card": p.main, "sender": "+989830009417", "amount": rials,
		"balance_follows": true, "received_at": date.Now(p.Context()).Unix(),
	}
	for key, value := range with {
		body[key] = value
	}

	return p.ask("deposits", map[string]any{"deposits": []any{body}}).AssertOK().
		JSON[struct {
		Deposits []struct {
			Status string `json:"status"`
		} `json:"deposits"`
	}]().Deposits[0].Status
}

type inbox struct {
	Deposits []struct {
		ID      int64  `json:"id"`
		Review  bool   `json:"review"`
		Payment *int64 `json:"payment"`
	} `json:"deposits"`
	Waiting []inboxPayment `json:"waiting"`
	Paid    []inboxPayment `json:"paid"`
}

type inboxPayment struct {
	ID      int64    `json:"id"`
	Cards   []string `json:"cards"`
	Claimed bool     `json:"claimed"`
}

func (p phone) inbox() inbox {
	p.t.Helper()

	return p.ask("inbox", nil).AssertOK().JSON[inbox]()
}

func (p phone) done(action string, body map[string]any) bool {
	p.t.Helper()

	return p.ask(action, body).AssertOK().JSON[struct {
		Done bool `json:"done"`
	}]().Done
}

func smsID(text string) string {
	sum := sha256.Sum256([]byte(text))

	return hex.EncodeToString(sum[:])
}

func (s *site) order(tomans int64, id string) (pardakht.Payment, error) {
	return pardakht.Start(s.Context(), pardakht.Order{ID: id, Amount: pardakht.Toman(tomans), CallbackURL: "https://shop.test/callback?order=7"})
}

func (s *site) start(tomans int64) pardakht.Payment {
	s.t.Helper()
	payment, err := s.order(tomans, rand.Text())
	if err != nil {
		s.t.Fatal(err)
	}

	return payment
}

func payable(payment pardakht.Payment) int64 {
	rials, _ := strconv.ParseInt(payment.Meta["payable"], 10, 64)

	return rials
}

// expect verifies a payment, and wants an error with the code, or a paid
// payment when the code is empty.
func (s *site) expect(payment pardakht.Payment, code pardakht.Code) pardakht.Payment {
	s.t.Helper()

	return s.expectBack(payment, nil, code)
}

func (s *site) expectBack(payment pardakht.Payment, callback url.Values, code pardakht.Code) pardakht.Payment {
	s.t.Helper()
	verified, err := pardakht.Verify(s.Context(), payment, callback)
	s.wantCode(err, code)
	if code == "" && !verified.Paid() {
		s.t.Errorf("got %+v, and not a paid payment", verified)
	}

	return verified
}

func (s *site) wantCode(err error, code pardakht.Code) {
	s.t.Helper()
	got := pardakht.Code("")
	if err != nil {
		got = pardakht.CodeOf(err)
	}
	if got != code {
		s.t.Errorf("got the code %q (%v), and not %q", got, err, code)
	}
}

func (s *site) status(payment pardakht.Payment) string {
	s.t.Helper()
	status, err := db.Table("card_to_card_payments").Where("token", "=", payment.Token).Value[string](s.Context(), "status")
	if err != nil {
		s.t.Fatal(err)
	}

	return status
}

func want[T comparable](t *testing.T, got, want T) {
	t.Helper()
	if got != want {
		t.Errorf("got %v, and not %v", got, want)
	}
}

// show returns the payment as its customer gets it.
func (s *site) show(payment pardakht.Payment) *webtest.Response {
	s.t.Helper()

	return s.GetJSON("/payments/" + payment.Token)
}

var errMail = errors.New("no mail server")

func failing(context.Context, cardtocard.PaymentConfirmed) error { return errMail }

func has(t *testing.T, text string, parts ...string) {
	t.Helper()
	for _, part := range parts {
		if !strings.Contains(text, part) {
			t.Errorf("%q is missing", part)
		}
	}
}

// manager is a user of the application.
type manager struct{ ID int64 }

func (m manager) AuthIdentifier() string  { return jsonOf(m.ID) }
func (manager) AuthPassword() string      { return "" }
func (manager) AuthRememberToken() string { return "" }
