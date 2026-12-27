package cardtocard_test

import (
	"errors"
	"strings"
	"testing"
	"time"

	cardtocard "github.com/spirket/laravel-card-to-card"
)

const pasargad = "5022291234567897"

func (s *site) add(number, holder string) string {
	s.t.Helper()
	card, err := cardtocard.AddCard(s.Context(), cardtocard.Card{Number: number, Holder: holder})
	if err != nil {
		s.t.Fatal(err)
	}

	return card.ID
}

func (s *site) remove(id string) bool {
	s.t.Helper()
	done, err := cardtocard.RemoveCard(s.Context(), id)
	if err != nil {
		s.t.Fatal(err)
	}

	return done
}

func TestCustomersSeeACardOfTheManagerWhenAPhoneHasItsSMS(t *testing.T) {
	s := newSite(t, func(cfg *cardtocard.Config) { cfg.Cards = nil })
	id := s.add("۵۰۲۲ ۲۹۱۲ ۳۴۵۶ ۷۸۹۷", " سارا احمدی ")
	p := s.phone([]string{}...)
	ready, err := cardtocard.Ready(s.Context())
	want(t, ready, false)
	want(t, err, nil)
	p.ask("sync", map[string]any{"cards": []string{id}}).AssertJSONPath("cards.0.id", id).AssertJSONPath("cards.0.number", "5022 **** **** 7897")

	payment := s.start(250_000)
	s.Get(path(payment.RedirectURL)).AssertSeeHTML(`data-copy="` + pasargad + `"`)
	want(t, p.deposit(payable(payment), map[string]any{"card": id}), "matched")
}

func TestARemovedCardStopsNoOtherCardAndLosesNoDeposit(t *testing.T) {
	s := newSite(t, nil)
	id := s.add(pasargad, "سارا")
	p := s.phone("main", id)
	payment := s.start(250_000)
	want(t, s.remove(id), true)
	want(t, s.remove(id), false)

	p.ask("sync", map[string]any{"cards": []string{"main", id, "gone"}}).AssertOK().AssertJSONPath("cards.1.id", "second").AssertJSONMissingPath("cards.2")
	s.TravelTo(noon.Add(time.Second))
	s.start(250_000)
	want(t, strings.Join(p.inbox().Waiting[0].Cards, ","), "main")
	want(t, p.deposit(payable(payment), map[string]any{"card": id}), "matched")

	// The phone still has its SMS, so it is back at once.
	want(t, s.add(pasargad, "مریم"), id)
	s.TravelTo(noon.Add(2 * time.Second))
	s.start(250_000)
	want(t, strings.Join(p.inbox().Waiting[0].Cards, ","), "main,"+id)
}

func TestACardIsAddedOnce(t *testing.T) {
	s := newSite(t, nil)
	s.add(pasargad, "سارا")
	for _, number := range []string{pasargad, "6037991234567893"} {
		_, err := cardtocard.AddCard(s.Context(), cardtocard.Card{Number: number, Holder: "سارا"})
		var wrong *cardtocard.CardError
		want(t, errors.As(err, &wrong) && wrong.Taken, true)
	}
}

func TestTheManagerAddsChangesAndRemovesACard(t *testing.T) {
	s := newSite(t, nil)
	s.Get("/admin/cards").AssertForbidden()
	s.PostJSON("/admin/cards", map[string]string{"number": pasargad, "holder": "سارا"}).AssertForbidden()
	s.PutJSON("/admin/cards/panel-1", nil).AssertForbidden()
	s.DeleteJSON("/admin/cards/panel-1").AssertForbidden()
	s.AssertDatabaseEmpty("card_to_card_cards")

	c := s.ActingAs(&manager{ID: 1})
	id := c.PostJSON("/admin/cards", map[string]string{"number": pasargad, "holder": "سارا </script>", "sheba": sheba[2:]}).AssertCreated().
		AssertJSONPath("sheba", sheba).AssertJSONPath("changeable", true).AssertJSONPath("phone", "none").
		JSON[struct {
		ID string `json:"id"`
	}]().ID
	c.Get("/admin/cards").AssertOK().AssertSee("۵۰۲۲ ۲۹۱۲ ۳۴۵۶ ۷۸۹۷").AssertSee("از تنظیمات سایت").AssertSeeHTML(`base: "/admin/cards"`).
		AssertDontSeeHTML("سارا </script>").AssertDontSeeHTML("ZgotmplZ").AssertHeader("X-Frame-Options", "DENY")

	s.phone("main", id)
	one := "/admin/cards/" + id
	c.PutJSON(one, map[string]any{"number": "6037991234567893", "holder": "مریم", "bank": nil}).AssertExactJSON(map[string]bool{"done": true})
	c.GetJSON("/admin/cards").AssertJSONPath("cards.2.holder", "مریم").AssertJSONPath("cards.2.number", pasargad).AssertJSONPath("cards.2.sheba", "").
		AssertJSONPath("cards.2.phone", "online").AssertJSONPath("cards.0.changeable", false).AssertJSONPath("cards.1.phone", "none")
	s.TravelTo(noon.Add(61 * time.Minute))
	c.GetJSON("/admin/cards").AssertJSONPath("cards.2.phone", "away")

	c.DeleteJSON(one).AssertExactJSON(map[string]bool{"done": true})
	for _, other := range []string{id, "main", "panel-x"} {
		c.DeleteJSON("/admin/cards/" + other).AssertExactJSON(map[string]bool{"done": false})
		c.PutJSON("/admin/cards/"+other, map[string]string{"holder": "x"}).AssertExactJSON(map[string]bool{"done": false})
	}
	c.GetJSON("/admin/cards").AssertJSONMissingPath("cards.2")
}

func TestThePageSaysWhichFieldIsWrong(t *testing.T) {
	c := newSite(t, nil).ActingAs(&manager{ID: 1})
	for _, wrong := range []struct {
		key, value, field string
		taken             bool
	}{
		{"number", "5022291234567890", "number", false},
		{"number", "", "number", false},
		{"number", "6037-9912-3456-7893", "number", true},
		{"holder", " ", "holder", false},
		{"bank", strings.Repeat("ب", 51), "bank", false},
		{"account", "12-a", "account", false},
		{"sheba", "IR120620000000123456789012", "sheba", false},
	} {
		body := map[string]string{"number": pasargad, "holder": "سارا"}
		body[wrong.key] = wrong.value
		c.PostJSON("/admin/cards", body).AssertUnprocessable().AssertExactJSON(map[string]any{"field": wrong.field, "taken": wrong.taken})
	}
	c.AssertDatabaseEmpty("card_to_card_cards")
}
