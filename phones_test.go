package cardtocard_test

import (
	"crypto/elliptic"
	"encoding/json"
	"encoding/xml"
	"os"
	"strings"
	"testing"
	"time"

	laravel "go.laravel.com"
	"go.laravel.com/config"
	"go.laravel.com/db"
	"go.laravel.com/db/sqlite"

	cardtocard "github.com/spirket/laravel-card-to-card"
	pardakht "github.com/spirket/laravel-pardakht"
)

func (s *site) pair(code, key string, status int) {
	s.t.Helper()
	s.PostJSON("/card-to-card/app/pair", map[string]string{"code": code, "public_key": key}).AssertStatus(status)
}

func TestACodePairsOnePhone(t *testing.T) {
	s := newSite(t, nil)
	_, key := newKey(t, elliptic.P256())
	link, err := cardtocard.Pair(s.Context(), "Shop phone")
	if err != nil {
		t.Fatal(err)
	}
	want(t, link.URL(), "card-to-card://pair?site=http%3A%2F%2Flocalhost%2Fcard-to-card&code="+link.Code)
	text, _ := json.Marshal(link)
	has(t, string(text), `"qr":"data:image/svg+xml;base64,`, `"code":"`+link.Code)
	picture, err := link.QR()
	if err != nil || xml.Unmarshal([]byte(picture), &struct{ XMLName xml.Name }{}) != nil {
		t.Errorf("got the QR code %q, %v", picture, err)
	}
	connected := func() bool {
		is, err := cardtocard.Connected(s.Context(), link.Phone)
		if err != nil {
			t.Fatal(err)
		}

		return is
	}
	want(t, connected(), false)

	body := map[string]string{"code": strings.ToLower(link.Code), "public_key": key}
	s.PostJSON("/card-to-card/app/pair", body).AssertOK().
		AssertJSONPath("device", link.Phone).AssertJSONPath("cards.0.number", "6037 **** **** 7893").AssertJSONPath("sms_patterns", []string{})
	want(t, connected(), true)
	s.PostJSON("/card-to-card/app/pair", body).AssertUnprocessable()
	s.AssertDatabaseHas("card_to_card_devices", db.Values{"id": link.Phone, "code_hash": nil})
}

func TestACodeEndsAfterTenMinutes(t *testing.T) {
	s := newSite(t, nil)
	_, key := newKey(t, elliptic.P256())
	code := s.code()
	s.Travel(11 * time.Minute)
	s.pair(code, key, 422)
}

func TestOnlyAP256KeyPairs(t *testing.T) {
	s := newSite(t, nil)
	_, other := newKey(t, elliptic.P384())
	_, key := newKey(t, elliptic.P256())
	code := s.code()
	for _, wrong := range []string{"", "nonsense", other} {
		s.pair(code, wrong, 422)
	}
	s.pair(code, key, 200)
}

func TestGuessingCodesIsSlowedDown(t *testing.T) {
	s := newSite(t, nil)
	_, key := newKey(t, elliptic.P256())
	for range 10 {
		s.pair("WRONG", key, 422)
	}
	s.pair("WRONG", key, 429)
}

func TestARequestNeedsThePhonesOwnSignature(t *testing.T) {
	s := newSite(t, nil)
	p := s.phone()
	other, _ := newKey(t, elliptic.P256())
	phone{s, p.id, other}.ask("inbox", nil).AssertUnauthorized()
	phone{s, p.id + 1, p.key}.ask("inbox", nil).AssertUnauthorized()
	// A signature of one action is not good for another.
	p.askAs("inbox", "sync", nil, noon.Unix()).AssertUnauthorized()
	s.PostJSON("/card-to-card/app/inbox", nil).AssertUnauthorized()
	p.ask("inbox", nil).AssertOK()
	p.askAs("inbox", "inbox", nil, noon.Unix()-301).AssertConflict().AssertExactJSON(map[string]any{"error": "clock", "time": noon.Unix()})
}

func TestAPhoneThatIsCutOffCanDoNothing(t *testing.T) {
	s := newSite(t, nil)
	p := s.phone()
	s.Command("card-to-card:phones").AssertSuccessful().AssertOutputContains("test")
	s.Command("card-to-card:phones --revoke=1000").AssertFailed()
	want(t, p.done("leave", nil), true)
	p.ask("inbox", nil).AssertUnauthorized()
	ready, err := cardtocard.Ready(s.Context())
	want(t, ready, false)
	want(t, err, nil)
}

func TestAWrongDepositIsRefused(t *testing.T) {
	s := newSite(t, nil)
	p := s.phone()
	for name, with := range map[string]map[string]any{
		"no amount":                        {"amount": 0},
		"a card of nobody":                 {"card": "other"},
		"a bad id":                         {"sms_id": "x"},
		"from the future":                  {"received_at": noon.Unix() + 86400},
		"an amount in text that isn't one": {"amount": "many"},
	} {
		body := map[string]any{"sms_id": smsID("a"), "card": "main", "sender": "bank", "amount": 1000, "balance_follows": nil, "received_at": noon.Unix()}
		for key, value := range with {
			body[key] = value
		}
		if got := p.ask("deposits", map[string]any{"deposits": []any{body}}); got.Status != 422 {
			t.Errorf("%s: got %d", name, got.Status)
		}
	}
	s.AssertDatabaseEmpty("card_to_card_deposits")
}

func TestThePairCommandShowsTheAddressAndTheCode(t *testing.T) {
	s := newSite(t, nil)
	s.Command("card-to-card:pair 'Shop phone'").AssertSuccessful().AssertOutputContains("http://localhost/card-to-card").AssertOutputContains("█")
	s.AssertDatabaseHas("card_to_card_devices", db.Values{"name": "Shop phone"})
}

func TestThePageOfThePhonesIsForASignedInUser(t *testing.T) {
	s := newSite(t, nil)
	s.Get("/admin/phones").AssertForbidden()
	s.PostJSON("/admin/phones", nil).AssertForbidden()
	s.DeleteJSON("/admin/phones/1").AssertForbidden()
	s.AssertDatabaseEmpty("card_to_card_devices")

	c := s.ActingAs(&manager{ID: 1})
	c.Get("/admin/phones").AssertOK().AssertSee("هنوز گوشی‌ای وصل نیست").AssertHeader("X-Frame-Options", "DENY").
		AssertSeeHTML(`base: "/admin/phones"`)
	link := c.PostJSON("/admin/phones", map[string]string{"name": "<b>گوشی</b>"}).AssertCreated().AssertHeader("Cache-Control", "no-store").
		JSON[struct {
		Phone int64  `json:"phone"`
		Code  string `json:"code"`
	}]()
	one := "/admin/phones/" + jsonOf(link.Phone)
	c.GetJSON(one).AssertExactJSON(map[string]bool{"connected": false})
	_, key := newKey(t, elliptic.P256())
	s.pair(link.Code, key, 200)
	c.GetJSON(one).AssertExactJSON(map[string]bool{"connected": true})
	c.Get("/admin/phones").AssertSee("<b>گوشی</b>").AssertDontSeeHTML("<b>گوشی</b></b>").AssertDontSee(link.Code)
	c.GetJSON("/admin/phones").AssertJSONPath("phones.0.online", true)
	c.DeleteJSON(one).AssertExactJSON(map[string]bool{"done": true})
	c.GetJSON("/admin/phones").AssertExactJSON(map[string]any{"phones": []any{}})
}

func jsonOf(value any) string {
	text, _ := json.Marshal(value)

	return string(text)
}

func TestThePageShowsTheCardAndFollowsThePayment(t *testing.T) {
	s := newSite(t, func(cfg *cardtocard.Config) { cfg.Logo = "https://shop.test/logo.png" })
	p := s.phone()
	payment := s.start(250_000)
	page := path(payment.RedirectURL)
	s.Get(page).AssertOK().
		AssertSee("۶۰۳۷ ۹۹۱۲ ۳۴۵۶ ۷۸۹۳").
		AssertSeeHTML(`data-copy="`+payment.Meta["payable"]+`"`).
		AssertSeeHTML("https://shop.test/callback?order=7&amp;card-to-card="+payment.Token).
		AssertSeeHTML(`src="https://shop.test/logo.png"`).
		AssertSeeHTML("/card-to-card/fonts/vazirmatn.woff2").
		AssertDontSeeHTML("ZgotmplZ").
		AssertHeader("X-Frame-Options", "DENY")
	s.GetJSON(page + "/status").AssertExactJSON(map[string]any{"paid": false, "claimed": false, "seconds_left": 600})
	s.PostJSON(page+"/claim", nil).AssertJSONPath("claimed", true)
	want(t, p.inbox().Waiting[0].Claimed, true)
	p.deposit(payable(payment), nil)
	s.GetJSON(page+"/status").AssertJSONPath("paid", true)
	s.Get("/card-to-card/pay/nobody").AssertNotFound()
	s.Get("/card-to-card/fonts/lalezar.woff2").AssertOK().AssertHeader("Content-Type", "font/woff2")
	s.Get("/card-to-card").AssertExactJSON(map[string]int{"card-to-card": 1})
}

func TestAutomaticConfirmationCanBeTurnedOffInTheApp(t *testing.T) {
	s := newSite(t, nil)
	p := s.phone()
	p.ask("automatic", map[string]any{"on": "false"}).AssertUnprocessable()
	p.ask("automatic", map[string]any{"on": false}).AssertOK().AssertJSONPath("automatic", false)
	want(t, p.deposit(payable(s.start(250_000)), nil), "review")
	list := p.inbox()
	want(t, *list.Deposits[0].Payment, list.Waiting[0].ID)
	want(t, p.done("confirm", map[string]any{"payment": list.Waiting[0].ID, "deposit": list.Deposits[0].ID}), true)
	p.ask("automatic", map[string]any{"on": true}).AssertJSONPath("automatic", true)
	want(t, p.deposit(payable(s.start(250_000)), nil), "matched")
}

func TestAHeldDepositPaysOnlyAfterTheAppSaysThatItIsForThisShop(t *testing.T) {
	s := newSite(t, nil)
	p := s.phone()
	ours, theirs := s.start(250_000), s.start(250_000)
	hold := func(name string) map[string]any { return map[string]any{"sms_id": smsID(name), "hold": true} }
	want(t, p.deposit(payable(ours), hold("a")), "held")
	want(t, p.deposit(payable(ours), hold("a")), "held")
	want(t, p.deposit(payable(theirs), hold("b")), "held")
	want(t, p.deposit(1230, hold("c")), "unmatched")
	want(t, s.status(ours), "pending")

	settle := func(name string, ours bool) bool {
		return p.done("settle", map[string]any{"sms_id": smsID(name), "ours": ours})
	}
	want(t, settle("a", true), true)
	want(t, settle("a", true), false)
	want(t, settle("b", false), true)
	want(t, settle("c", true), false)
	want(t, s.status(ours), "paid")
	want(t, s.status(theirs), "pending")
	want(t, len(p.inbox().Deposits), 1)
}

func TestTheSettingsAreChecked(t *testing.T) {
	good := map[string]string{"CARD_TO_CARD_CARD": "6037-9912-3456-7893", "CARD_TO_CARD_HOLDER": "سارا احمدی"}
	for name, wrong := range map[string]map[string]string{
		"":                 {},
		"is wrong":         {"CARD_TO_CARD_CARD": "6037991234567890"},
		"has no holder":    {"CARD_TO_CARD_HOLDER": " "},
		"ReserveFor":       {"CARD_TO_CARD_RESERVE_MINUTES": "5"},
		"MaxExtra":         {"CARD_TO_CARD_MAX_EXTRA": "0"},
		"set CARD_TO_CARD": {"CARD_TO_CARD_CARD": ""},
	} {
		vars := map[string]string{"APP_KEY": "base64:YWFhYWFhYWFhYWFhYWFhYWFhYWFhYWFhYWFhYWFhYWE=", "DATABASE_URL": "sqlite://:memory:"}
		for _, set := range []map[string]string{good, wrong} {
			for key, value := range set {
				vars[key] = value
			}
		}
		cards := cardtocard.New()
		_, err := laravel.New(laravel.Options{Env: config.NewEnv(vars), Packages: []laravel.Package{pardakht.New(cards), cards}, Drivers: []db.Driver{sqlite.Driver}})
		if name == "" && err != nil || name != "" && (err == nil || !strings.Contains(err.Error(), name)) {
			t.Errorf("%q: got %v", name, err)
		}
	}
}

// The views of the languages are written apart, and the rest of the pages is
// shared. This finds a sentence that was changed in one of them only.
func TestTheViewsSayTheSameAsInPHP(t *testing.T) {
	for _, page := range []string{"pay", "phones"} {
		ours, err := os.ReadFile("views/" + page + ".html")
		if err != nil {
			t.Fatal(err)
		}
		theirs, err := os.ReadFile("php/resources/views/" + page + ".blade.php")
		if err != nil {
			t.Fatal(err)
		}
		html := string(theirs[strings.Index(string(theirs), "<!DOCTYPE"):])
		want(t, strings.Join(persianWords(string(ours)), " "), strings.Join(persianWords(html), " "))
	}
}

func persianWords(text string) []string {
	return strings.FieldsFunc(text, func(r rune) bool { return r < 0x600 || r > 0x6ff })
}
