package cardtocard_test

import (
	"crypto/elliptic"
	"encoding/json"
	"encoding/xml"
	"strings"
	"testing"
	"time"

	"go.laravel.com/db"

	cardtocard "github.com/spirket/laravel-card-to-card"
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
		body := map[string]any{"sms_id": smsID("a"), "card": s.main, "sender": "bank", "amount": 1000, "balance_follows": nil, "received_at": noon.Unix()}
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

func TestTheManagerConnectsAndCutsOffAPhoneWithTheAPI(t *testing.T) {
	s := newSite(t, nil)
	s.GetJSON("/admin/phones").AssertForbidden()
	s.PostJSON("/admin/phones", nil).AssertForbidden()
	s.GetJSON("/admin/phones/1").AssertForbidden()
	s.DeleteJSON("/admin/phones/1").AssertForbidden()
	s.AssertDatabaseEmpty("card_to_card_devices")

	c := s.ActingAs(&manager{ID: 1})
	c.GetJSON("/admin/phones").AssertExactJSON(map[string]any{"phones": []any{}})
	link := c.PostJSON("/admin/phones", map[string]string{"name": " گوشی "}).AssertCreated().AssertHeader("Cache-Control", "no-store").
		JSON[struct {
		Phone int64  `json:"phone"`
		Code  string `json:"code"`
	}]()
	one := "/admin/phones/" + jsonOf(link.Phone)
	c.GetJSON(one).AssertExactJSON(map[string]bool{"connected": false})
	_, key := newKey(t, elliptic.P256())
	s.pair(link.Code, key, 200)
	c.GetJSON(one).AssertExactJSON(map[string]bool{"connected": true})
	c.GetJSON("/admin/phones").AssertExactJSON(map[string]any{"phones": []any{
		map[string]any{"id": link.Phone, "name": "گوشی", "cards": []string{}, "last_seen_at": noon.Unix(), "online": true, "iphone": false, "last_sms": nil},
	}})
	c.DeleteJSON(one).AssertNoContent()
	c.DeleteJSON(one).AssertNotFound()
	c.GetJSON("/admin/phones").AssertExactJSON(map[string]any{"phones": []any{}})
}

func jsonOf(value any) string {
	text, _ := json.Marshal(value)

	return string(text)
}

func TestTheCustomersPageHasAllThatItNeedsAsJSON(t *testing.T) {
	s := newSite(t, func(cfg *cardtocard.Config) { cfg.Shop, cfg.Logo = "فروشگاه", "https://shop.test/logo.png" })
	p := s.phone()
	payment := s.start(250_000)
	want(t, payment.RedirectURL, "")
	s.show(payment).AssertOK().AssertHeader("Cache-Control", "no-store").AssertExactJSON(map[string]any{
		"token": payment.Token, "status": "pending", "amount": 2_500_000, "payable": payable(payment),
		"cards":      []any{map[string]string{"id": s.main, "number": "6037991234567893", "holder": "سارا احمدی", "bank": "ملی", "account": "", "sheba": ""}},
		"started_at": noon.Unix(), "expires_at": noon.Unix() + 600, "seconds_left": 600, "claimed": false,
		"back_url": "https://shop.test/callback?order=7&card-to-card=" + payment.Token, "shop": "فروشگاه", "logo": "https://shop.test/logo.png",
	})
	s.PostJSON("/payments/"+payment.Token+"/claim", nil).AssertJSONPath("claimed", true)
	want(t, p.inbox().Waiting[0].Claimed, true)
	p.deposit(payable(payment), nil)
	s.show(payment).AssertJSONPath("status", "paid")
	s.GetJSON("/payments/nobody").AssertNotFound()
	s.PostJSON("/payments/nobody/claim", nil).AssertNotFound()
	s.Get("/card-to-card").AssertExactJSON(map[string]int{"card-to-card": 1})

	other := s.start(250_000)
	p.deposit(payable(other), map[string]any{"balance_follows": false})
	s.show(other).AssertJSONPath("status", "review")
	late := s.start(250_000)
	s.Travel(10 * time.Minute)
	s.show(late).AssertJSONPath("status", "expired").AssertJSONPath("seconds_left", 0)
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
