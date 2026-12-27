package cardtocard

import (
	"errors"
	"fmt"
	"slices"
	"strings"
	"time"

	"go.laravel.com/config"

	pardakht "github.com/spirket/laravel-pardakht"
)

// Config has the settings. The environment fills it, and the functions that
// [New] is given can change it.
type Config struct {
	// Cards are the cards that customers pay to. With several, the customer
	// chooses among those whose phone is connected. CARD_TO_CARD_CARD,
	// CARD_TO_CARD_HOLDER, CARD_TO_CARD_BANK, CARD_TO_CARD_ACCOUNT, and
	// CARD_TO_CARD_SHEBA set the first, whose ID is main. The same names with
	// _2 at the end set the second, whose ID is card-2, and so on up to _20.
	Cards []Card
	// Shop is the name that the payment page and the app show.
	// CARD_TO_CARD_SHOP sets it, and it is APP_NAME otherwise.
	Shop string
	// Logo is the address of the shop's logo, a square picture, better with
	// https. CARD_TO_CARD_LOGO sets it.
	Logo string
	// PayFor is how long the customer has to pay. CARD_TO_CARD_MINUTES sets
	// it, and it is 10 minutes otherwise.
	PayFor time.Duration
	// ReserveFor is how long no other payment gets the same amount. The time
	// after PayFor is for an SMS that comes late. CARD_TO_CARD_RESERVE_MINUTES
	// sets it, and it is 15 minutes otherwise.
	ReserveFor time.Duration
	// MaxExtra is the most tomans that are added to an order to make its
	// amount unique. The least is one. CARD_TO_CARD_MAX_EXTRA sets it, and it
	// is 999 otherwise.
	MaxExtra int
	// ReviewAbove sends payments of this amount or more to a person. Zero
	// confirms all of them. CARD_TO_CARD_REVIEW_ABOVE sets it in tomans.
	ReviewAbove pardakht.Money
	// CheckBalance sends a deposit to a person when the balance in its SMS
	// doesn't follow from the SMS before it, which catches forged messages.
	// CARD_TO_CARD_CHECK_BALANCE sets it, and it is on otherwise.
	CheckBalance bool
	// PhoneTimeout is after how long without a word from the phone the gateway
	// stops taking payments. Android lets the app speak about every 15
	// minutes. CARD_TO_CARD_PHONE_TIMEOUT sets its minutes, 60 otherwise.
	PhoneTimeout time.Duration
	// SMSPatterns are for a bank whose message the app can't read by itself:
	// regular expressions with the groups "amount" and, if the message has
	// them, "balance", "account", and "unit", such as
	// `variz (?<amount>\d+) (?<unit>rial|toman)`. Digits are Latin and without
	// separators when they are tried.
	SMSPatterns []string
	// AppURL is where a manager downloads the app. CARD_TO_CARD_APP_URL sets
	// it, and an empty one shows no link.
	AppURL string
	// Path is where the payment page and the app's requests are.
	// CARD_TO_CARD_PATH sets it, and it is card-to-card otherwise.
	Path string
}

func readConfig(env *config.Env, change []func(*Config)) (Config, error) {
	minutes := func(name string, fallback int) time.Duration {
		return time.Duration(env.Int(name, fallback)) * time.Minute
	}
	cfg := Config{
		Shop:         env.String("CARD_TO_CARD_SHOP", env.String("APP_NAME", "Laravel")),
		Logo:         env.String("CARD_TO_CARD_LOGO"),
		PayFor:       minutes("CARD_TO_CARD_MINUTES", 10),
		ReserveFor:   minutes("CARD_TO_CARD_RESERVE_MINUTES", 15),
		MaxExtra:     env.Int("CARD_TO_CARD_MAX_EXTRA", 999),
		ReviewAbove:  pardakht.Toman(int64(env.Int("CARD_TO_CARD_REVIEW_ABOVE", 0))),
		CheckBalance: env.Bool("CARD_TO_CARD_CHECK_BALANCE", true),
		PhoneTimeout: minutes("CARD_TO_CARD_PHONE_TIMEOUT", 60),
		SMSPatterns:  []string{},
		AppURL:       env.String("CARD_TO_CARD_APP_URL", "https://spirket.github.io/laravel-card-to-card/fa/app/"),
		Path:         env.String("CARD_TO_CARD_PATH", "card-to-card"),
	}
	for i := 1; i <= 20; i++ {
		id, end := "main", ""
		if i > 1 {
			id, end = fmt.Sprintf("card-%d", i), fmt.Sprintf("_%d", i)
		}
		if number := env.String("CARD_TO_CARD_CARD" + end); number != "" {
			cfg.Cards = append(cfg.Cards, Card{
				ID: id, Number: number, Holder: env.String("CARD_TO_CARD_HOLDER" + end), Bank: env.String("CARD_TO_CARD_BANK" + end),
				Account: env.String("CARD_TO_CARD_ACCOUNT" + end), Sheba: env.String("CARD_TO_CARD_SHEBA" + end),
			})
		}
	}
	for _, change := range change {
		change(&cfg)
	}

	return cfg, cfg.check()
}

// check cleans the cards and returns what is wrong, before a customer pays to
// a wrong card.
func (c *Config) check() error {
	if len(c.Cards) == 0 {
		return errors.New("card-to-card: set CARD_TO_CARD_CARD and CARD_TO_CARD_HOLDER in .env")
	}
	var ids []string
	c.Cards = slices.Clone(c.Cards)
	for i := range c.Cards {
		card := &c.Cards[i]
		card.Number = strings.Map(func(r rune) rune {
			if r < '0' || r > '9' {
				return -1
			}

			return r
		}, card.Number)
		card.Holder = strings.TrimSpace(card.Holder)
		card.Account = strings.TrimSpace(card.Account)
		card.Sheba = cleanSheba(card.Sheba)
		switch {
		case card.ID == "" || slices.Contains(ids, card.ID):
			return fmt.Errorf("card-to-card: each card needs an ID of its own, and %q isn't one", card.ID)
		case !validCard(card.Number):
			return fmt.Errorf("card-to-card: the number of the card %q is wrong. Check each digit, because the customers pay to it", card.ID)
		case card.Holder == "":
			return fmt.Errorf("card-to-card: the card %q has no holder. The customers compare it with what their bank shows", card.ID)
		case card.Account != "" && !account.MatchString(card.Account):
			return fmt.Errorf("card-to-card: the account number of the card %q must have only digits, with dots or dashes between them", card.ID)
		case card.Sheba != "" && !validSheba(card.Sheba):
			return fmt.Errorf("card-to-card: the Sheba of the card %q is wrong. Check each digit, because the customers pay to it", card.ID)
		}
		ids = append(ids, card.ID)
	}
	if c.PayFor < time.Minute || c.ReserveFor < c.PayFor {
		return errors.New("card-to-card: ReserveFor must not be less than PayFor, which must be at least a minute")
	}
	if c.MaxExtra < 1 {
		return errors.New("card-to-card: MaxExtra must be at least 1")
	}
	if c.SMSPatterns == nil {
		c.SMSPatterns = []string{} // the app expects a list
	}

	return nil
}

func (c *Config) card(id string) (Card, bool) {
	i := slices.IndexFunc(c.Cards, func(card Card) bool { return card.ID == id })
	if i < 0 {
		return Card{}, false
	}

	return c.Cards[i], true
}
