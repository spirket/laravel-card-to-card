package cardtocard_test

import (
	"testing"
	"time"

	"go.laravel.com/config"

	cardtocard "github.com/spirket/laravel-card-to-card"
)

const sheba = "IR110620000000123456789012"

func TestTheEnvironmentHasSeveralCards(t *testing.T) {
	var cards []cardtocard.Card
	err := cardtocard.New(func(cfg *cardtocard.Config) { cards = cfg.Cards }).Configure(config.NewEnv(map[string]string{
		"CARD_TO_CARD_CARD": "6037991234567893", "CARD_TO_CARD_HOLDER": "سارا", "CARD_TO_CARD_ACCOUNT": "0101234567001",
		"CARD_TO_CARD_CARD_3": "6104331234567890", "CARD_TO_CARD_HOLDER_3": "سارا", "CARD_TO_CARD_BANK_3": "ملت", "CARD_TO_CARD_SHEBA_3": sheba,
	}))
	if err != nil {
		t.Fatal(err)
	}
	want(t, len(cards), 2)
	want(t, cards[0], cardtocard.Card{ID: "main", Number: "6037991234567893", Holder: "سارا", Account: "0101234567001"})
	want(t, cards[1], cardtocard.Card{ID: "card-3", Number: "6104331234567890", Holder: "سارا", Bank: "ملت", Sheba: sheba})
}

func TestAWrongShebaOrAccountIsAnError(t *testing.T) {
	for _, change := range []func(*cardtocard.Card){
		func(card *cardtocard.Card) { card.Sheba = "IR120620000000123456789012" },
		func(card *cardtocard.Card) { card.Sheba = "IR1106" },
		func(card *cardtocard.Card) { card.Account = "12-a" },
	} {
		err := cardtocard.New(func(cfg *cardtocard.Config) {
			card := cardtocard.Card{ID: "main", Number: "6037991234567893", Holder: "سارا"}
			change(&card)
			cfg.Cards = []cardtocard.Card{card}
		}).Configure(config.NewEnv(nil))
		if err == nil {
			t.Error("a wrong number was taken")
		}
	}
}

func TestThePageShowsTheAccountAndTheSheba(t *testing.T) {
	s := newSite(t, func(cfg *cardtocard.Config) {
		cfg.Cards[0].Account, cfg.Cards[0].Sheba = "0101-234567.001", "11 0620 0000 0012 3456 7890 12"
	})
	s.phone("main", "second")
	s.Get(path(s.start(250_000).RedirectURL)).AssertOK().AssertSeeHTML(`data-copy="0101-234567.001"`).AssertSeeHTML(`data-copy="` + sheba + `"`).
		AssertSeeHTML("شماره حساب و شبا</summary>").AssertSee("IR۱۱ ۰۶۲۰")

	s = newSite(t, nil)
	s.phone("main")
	s.Get(path(s.start(250_000).RedirectURL)).AssertOK().AssertDontSeeHTML("<details>")
}

func TestAnAmountOfTheLastDaysIsUsedLast(t *testing.T) {
	s := newSite(t, func(cfg *cardtocard.Config) { cfg.MaxExtra = 3 })
	p := s.phone("main")
	first := s.start(250_000)
	s.Travel(time.Hour)
	p.ask("sync", map[string]any{"cards": []string{"main"}}).AssertOK()
	second, third := s.start(250_000), s.start(250_000)
	if payable(second) == payable(first) || payable(third) == payable(first) {
		t.Error("an amount of an hour ago was used while others were free")
	}
	want(t, payable(s.start(250_000)), payable(first))
}
