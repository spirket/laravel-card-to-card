package cardtocard_test

import (
	"context"
	"errors"
	"strings"
	"testing"
	"time"

	"go.laravel.com/cache"
	"go.laravel.com/db"

	cardtocard "github.com/spirket/laravel-card-to-card"
)

const pasargad = "5022291234567897"

func (s *site) add(card cardtocard.Card) string {
	s.t.Helper()
	added, err := cardtocard.AddCard(s.Context(), card)
	if err != nil {
		s.t.Fatal(err)
	}

	return added.ID
}

func (s *site) remove(id string) bool {
	s.t.Helper()
	done, err := cardtocard.RemoveCard(s.Context(), id)
	if err != nil {
		s.t.Fatal(err)
	}

	return done
}

// holders returns the holders of the cards.
func (s *site) holders() string {
	s.t.Helper()
	cards, err := cardtocard.Cards(s.Context())
	if err != nil {
		s.t.Fatal(err)
	}
	var names []string
	for _, card := range cards {
		names = append(names, card.Holder)
	}

	return strings.Join(names, ",")
}

func TestCustomersSeeACardWhenAPhoneHasItsSMS(t *testing.T) {
	s := newSite(t, nil)
	id := s.add(cardtocard.Card{Number: "۵۰۲۲ ۲۹۱۲ ۳۴۵۶ ۷۸۹۷", Holder: " سارا احمدی "})
	p := s.phone([]string{}...)
	ready, err := cardtocard.Ready(s.Context())
	want(t, ready, false)
	want(t, err, nil)
	p.ask("sync", map[string]any{"cards": []string{id}}).AssertJSONPath("cards.2.id", id).AssertJSONPath("cards.2.number", "5022 **** **** 7897")

	payment := s.start(250_000)
	s.Get(path(payment.RedirectURL)).AssertSeeHTML(`data-copy="` + pasargad + `"`)
	want(t, p.deposit(payable(payment), map[string]any{"card": id}), "matched")
}

func TestARemovedCardStopsNoOtherCardAndLosesNoDeposit(t *testing.T) {
	s := newSite(t, nil)
	id := s.add(cardtocard.Card{Number: pasargad, Holder: "سارا"})
	p := s.phone(s.main, id)
	payment := s.start(250_000)
	want(t, s.remove(id), true)
	want(t, s.remove(id), false)

	p.ask("sync", map[string]any{"cards": []string{s.main, id, "gone"}}).AssertOK().AssertJSONPath("cards.1.id", s.second).AssertJSONMissingPath("cards.2")
	s.TravelTo(noon.Add(time.Second))
	s.start(250_000)
	want(t, strings.Join(p.inbox().Waiting[0].Cards, ","), s.main)
	want(t, p.deposit(payable(payment), map[string]any{"card": id}), "matched")

	// The phone still has its SMS, so it is back at once.
	want(t, s.add(cardtocard.Card{Number: pasargad, Holder: "مریم"}), id)
	s.TravelTo(noon.Add(2 * time.Second))
	s.start(250_000)
	want(t, strings.Join(p.inbox().Waiting[0].Cards, ","), s.main+","+id)
}

func TestACardIsAddedOnce(t *testing.T) {
	s := newSite(t, nil)
	_, err := cardtocard.AddCard(s.Context(), cardtocard.Card{Number: "6037991234567893", Holder: "سارا"})
	var wrong *cardtocard.CardError
	want(t, errors.As(err, &wrong) && wrong.Taken, true)
}

func TestTheCardsAreCachedUntilOneChanges(t *testing.T) {
	s := newSite(t, nil)
	before := s.holders()
	if _, err := db.Table("card_to_card_cards").Update(s.Context(), db.Values{"holder": "x"}); err != nil {
		t.Fatal(err)
	}
	want(t, s.holders(), before)

	id := s.add(cardtocard.Card{Number: pasargad, Holder: "سارا"})
	want(t, s.holders(), "x,x,سارا")
	done, err := cardtocard.ChangeCard(s.Context(), cardtocard.Card{ID: id, Holder: "مریم"})
	want(t, done, true)
	want(t, err, nil)
	want(t, s.holders(), "x,x,مریم")
	want(t, s.remove(id), true)
	want(t, s.holders(), "x,x")
}

func TestTheCacheIsClearedAfterTheCommitToo(t *testing.T) {
	s := newSite(t, nil)
	err := db.Transaction(s.Context(), func(ctx context.Context) error {
		if _, err := cardtocard.AddCard(ctx, cardtocard.Card{Number: pasargad, Holder: "سارا"}); err != nil {
			return err
		}
		// What another request may do, which can't see the new card yet.
		return cache.Put(ctx, "card-to-card.cards", []any{}, time.Hour)
	})
	want(t, err, nil)
	want(t, strings.Count(s.holders(), ","), 2)
}

func TestTheManagerAddsChangesAndRemovesACardWithTheAPI(t *testing.T) {
	s := newSite(t, nil)
	s.GetJSON("/admin/cards").AssertForbidden()
	s.PostJSON("/admin/cards", map[string]string{"number": pasargad, "holder": "سارا"}).AssertForbidden()
	s.PutJSON("/admin/cards/"+s.main, map[string]string{"holder": "مریم"}).AssertForbidden()
	s.DeleteJSON("/admin/cards/" + s.main).AssertForbidden()
	want(t, s.holders(), "سارا احمدی,سارا احمدی")

	c := s.ActingAs(&manager{ID: 1})
	id := c.PostJSON("/admin/cards", map[string]string{"number": pasargad, "holder": "سارا", "sheba": sheba[2:]}).AssertCreated().
		AssertJSONPath("sheba", sheba).AssertJSONPath("phone", "none").
		JSON[struct {
		ID string `json:"id"`
	}]().ID

	s.phone(s.main, id)
	one := "/admin/cards/" + id
	c.PutJSON(one, map[string]any{"number": "6037991234567893", "holder": "مریم", "bank": nil}).AssertExactJSON(map[string]bool{"done": true})
	c.GetJSON("/admin/cards").AssertJSONPath("cards.2.holder", "مریم").AssertJSONPath("cards.2.number", pasargad).AssertJSONPath("cards.2.sheba", "").
		AssertJSONPath("cards.2.phone", "online").AssertJSONPath("cards.1.phone", "none")
	s.TravelTo(noon.Add(61 * time.Minute))
	c.GetJSON("/admin/cards").AssertJSONPath("cards.2.phone", "away")

	c.DeleteJSON(one).AssertExactJSON(map[string]bool{"done": true})
	for _, other := range []string{id, "main", "0", "1x"} {
		c.DeleteJSON("/admin/cards/" + other).AssertExactJSON(map[string]bool{"done": false})
		c.PutJSON("/admin/cards/"+other, map[string]string{"holder": "x"}).AssertExactJSON(map[string]bool{"done": false})
	}
	c.GetJSON("/admin/cards").AssertJSONMissingPath("cards.2")
}

func TestTheAPISaysWhichFieldIsWrong(t *testing.T) {
	s := newSite(t, nil)
	c := s.ActingAs(&manager{ID: 1})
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
		c.PostJSON("/admin/cards", body).AssertUnprocessable().
			AssertJSONPath("field", wrong.field).AssertJSONPath("taken", wrong.taken).AssertSee("message")
	}
	want(t, s.holders(), "سارا احمدی,سارا احمدی")
}
