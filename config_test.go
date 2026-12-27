package cardtocard_test

import (
	"testing"
	"time"

	cardtocard "github.com/spirket/laravel-card-to-card"
)

const sheba = "IR110620000000123456789012"

func TestThePageShowsTheAccountAndTheSheba(t *testing.T) {
	s := newSite(t, nil)
	s.phone(s.main, s.second)
	s.Get(path(s.start(250_000).RedirectURL)).AssertOK().AssertDontSeeHTML("<details>")
	done, err := cardtocard.ChangeCard(s.Context(), cardtocard.Card{
		ID: s.main, Holder: "سارا احمدی", Bank: "ملی", Account: "0101-234567.001", Sheba: "11 0620 0000 0012 3456 7890 12",
	})
	want(t, done, true)
	want(t, err, nil)
	s.Get(path(s.start(250_000).RedirectURL)).AssertOK().AssertSeeHTML(`data-copy="0101-234567.001"`).AssertSeeHTML(`data-copy="` + sheba + `"`).
		AssertSeeHTML("شماره حساب و شبا</summary>").AssertSee("IR۱۱ ۰۶۲۰")
}

func TestAnAmountOfTheLastDaysIsUsedLast(t *testing.T) {
	s := newSite(t, func(cfg *cardtocard.Config) { cfg.MaxExtra = 3 })
	p := s.phone(s.main)
	first := s.start(250_000)
	s.Travel(time.Hour)
	p.ask("sync", map[string]any{"cards": []string{s.main}}).AssertOK()
	second, third := s.start(250_000), s.start(250_000)
	if payable(second) == payable(first) || payable(third) == payable(first) {
		t.Error("an amount of an hour ago was used while others were free")
	}
	want(t, payable(s.start(250_000)), payable(first))
}
