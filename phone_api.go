package cardtocard

import (
	"context"
	"encoding/json"
	"io"
	"net/http"
	"regexp"
	"slices"
	"strings"

	"go.laravel.com/middleware"
	"go.laravel.com/routing"
	"go.laravel.com/web"
)

// PhoneRoutes adds what the app on the phone and the Shortcut of an iPhone ask.
// The address is the one that phones are connected to, so don't change it later.
// Call it in the bare routes of the application, because phones have no session:
//
//	Bare: func(route *routing.Router, _ *config.Config) {
//		cardtocard.PhoneRoutes(route.Prefix("/card-to-card"))
//	},
func PhoneRoutes(route *routing.Router) {
	route = route.Without(middleware.ValidateCSRFToken{})
	route.Get("/", home).Name(name + ".home")
	route.Post("/app/pair", pairPhone).Middleware(middleware.ThrottlePerMinute(10).WithBucket("card-to-card-pair"))
	route.Post("/iphone", answerIPhone).Name(name + ".iphone")
	route.Post("/app/{action}", answerPhone).
		Where("action", routing.In("sync", "deposits", "settle", "inbox", "confirm", "dismiss", "automatic", "leave"))
}

// home tells the app that the address is right.
func home(*web.Request) *web.Response { return web.JSON(map[string]int{name: 1}) }

// Every answer to the app has the server's time, by which the app corrects its
// own.

func pairPhone(r *web.Request) *web.Response {
	var asked struct {
		Code      string `json:"code"`
		PublicKey string `json:"public_key"`
	}
	body, err := io.ReadAll(r.Body)
	if err != nil {
		return web.Fail(err)
	}
	if json.Unmarshal(body, &asked) != nil {
		return answer(r, http.StatusUnprocessableEntity, map[string]any{"error": "code"})
	}
	id, err := connect(r, asked.Code, asked.PublicKey)
	if err != nil {
		return web.Fail(err)
	}
	if id == 0 {
		return answer(r, http.StatusUnprocessableEntity, map[string]any{"error": "code"})
	}
	cfg, err := Settings(r)
	if err != nil {
		return web.Fail(err)
	}
	about, err := shop(r, cfg)
	if err != nil {
		return web.Fail(err)
	}
	about["device"] = id

	return answer(r, http.StatusOK, about)
}

func answerPhone(r *web.Request) *web.Response {
	body, err := io.ReadAll(r.Body)
	if err != nil {
		return web.Fail(err)
	}
	action := r.PathValue("action")
	phone, refused, err := authenticate(r, r.Header, action, body)
	switch {
	case err != nil:
		return web.Fail(err)
	case refused == "clock":
		return answer(r, http.StatusConflict, map[string]any{"error": refused})
	case refused != "":
		return answer(r, http.StatusUnauthorized, map[string]any{"error": refused})
	}
	cfg, err := Settings(r)
	if err != nil {
		return web.Fail(err)
	}
	if cfg.Confirm == ByApplication && slices.Contains([]string{"confirm", "dismiss", "automatic"}, action) {
		return answer(r, http.StatusForbidden, map[string]any{"error": "application"}) // the phone only reports
	}
	var input phoneInput
	if len(body) > 0 && json.Unmarshal(body, &input) != nil {
		return answer(r, http.StatusUnprocessableEntity, map[string]any{"error": "invalid"})
	}
	var cards []string
	if action == "sync" || action == "deposits" {
		if cards, err = knownCards(r); err != nil {
			return web.Fail(err)
		}
	}
	// The phone keeps the SMS of a card that was removed, and must not go silent
	// for the other cards.
	if input.Cards != nil && len(input.Cards) <= 50 {
		input.Cards = slices.DeleteFunc(input.Cards, func(card string) bool { return !slices.Contains(cards, card) })
	}
	// PostgreSQL stores no NUL, and one such text must not keep back the deposits
	// after it.
	for i := range input.Deposits {
		one := &input.Deposits[i]
		one.Sender = strings.ReplaceAll(one.Sender, "\x00", "")
		if one.PayerName != nil {
			one.PayerName = known(strings.ReplaceAll(*one.PayerName, "\x00", ""))
		}
	}
	if field := input.wrong(r, action, cards); field != "" {
		return answer(r, http.StatusUnprocessableEntity, map[string]any{"error": "invalid", "fields": []string{field}})
	}
	result, err := input.do(r, cfg, phone, action)
	if err != nil {
		return web.Fail(err)
	}

	return answer(r, http.StatusOK, result)
}

// phoneInput has the fields of all the actions. Each uses its own.
type phoneInput struct {
	Cards    []string `json:"cards"`
	Deposits []report `json:"deposits"`
	SMSID    string   `json:"sms_id"`
	Ours     *bool    `json:"ours"`
	On       *bool    `json:"on"`
	Payment  *int64   `json:"payment"`
	Deposit  *int64   `json:"deposit"`
}

var (
	smsID    = regexp.MustCompile(`^[0-9a-f]{64}$`)
	lastFour = regexp.MustCompile(`^[0-9]{4}$`)
)

// wrong returns the first field that the action can't use, or an empty text.
func (i phoneInput) wrong(ctx context.Context, action string, known []string) string {
	switch action {
	case "sync":
		if i.Cards == nil || len(i.Cards) > 50 {
			return "cards"
		}
	case "deposits":
		if len(i.Deposits) == 0 || len(i.Deposits) > 100 {
			return "deposits"
		}
		for _, d := range i.Deposits {
			switch {
			case !smsID.MatchString(d.SMSID):
				return "sms_id"
			case !slices.Contains(known, d.Card):
				return "card"
			case d.Sender == "" || len([]rune(d.Sender)) > 50:
				return "sender"
			case d.Amount < 1 || d.Amount > 1e15:
				return "amount"
			case d.ReceivedAt < 1 || d.ReceivedAt > now(ctx)+phoneClock:
				return "received_at"
			case d.PayerCard != nil && !lastFour.MatchString(*d.PayerCard):
				return "payer_card"
			case d.PayerName != nil && (*d.PayerName == "" || len([]rune(*d.PayerName)) > 100):
				return "payer_name"
			}
		}
	case "settle":
		if !smsID.MatchString(i.SMSID) {
			return "sms_id"
		}
		if i.Ours == nil {
			return "ours"
		}
	case "automatic":
		if i.On == nil {
			return "on"
		}
	case "confirm":
		if i.Payment == nil {
			return "payment"
		}
	case "dismiss":
		if i.Deposit == nil {
			return "deposit"
		}
	}

	return ""
}

func (i phoneInput) do(ctx context.Context, cfg Config, phone int64, action string) (map[string]any, error) {
	done := func(ok bool, err error) (map[string]any, error) { return map[string]any{"done": ok}, err }
	switch action {
	case "sync":
		// Only a sync counts as a word from the phone, because the app sends
		// all earlier deposits before it.
		if err := seen(ctx, phone, i.Cards); err != nil {
			return nil, err
		}

		return shop(ctx, cfg)
	case "deposits":
		results := []map[string]any{}
		for _, d := range i.Deposits {
			status, err := d.add(ctx, cfg, phone)
			if err != nil {
				return nil, err // the app sends all of them again, and each counts once
			}
			results = append(results, map[string]any{"sms_id": d.SMSID, "status": status})
		}

		return map[string]any{"deposits": results}, nil
	case "settle":
		return done(settle(ctx, cfg, i.SMSID, *i.Ours))
	case "automatic":
		if err := SetAutomatic(ctx, *i.On); err != nil {
			return nil, err
		}

		return shop(ctx, cfg)
	case "leave":
		return done(Revoke(ctx, phone))
	case "inbox":
		return inbox(ctx, cfg)
	case "confirm":
		return done(confirmInApp(ctx, phone, *i.Payment, i.Deposit))
	}

	return done(closeDeposit(ctx, openDeposits(ctx).Where("id", "=", *i.Deposit), DepositDismissed, Decision{By: byPhone(phone)}))
}

// shop returns what the app shows of this site.
func shop(ctx context.Context, cfg Config) (map[string]any, error) {
	automatic, err := Automatic(ctx)
	if err != nil {
		return nil, err
	}
	phones, err := phonesOf(ctx, cfg)
	if err != nil {
		return nil, err
	}
	all, err := Cards(ctx)
	if err != nil {
		return nil, err
	}
	cards := make([]map[string]string, len(all))
	for i, card := range all {
		cards[i] = map[string]string{"id": card.ID, "number": card.masked(), "holder": card.Holder, "bank": card.Bank}
	}

	return map[string]any{
		"shop": cfg.Shop, "logo": cfg.Logo, "confirm": cfg.Confirm, "automatic": automatic && cfg.Confirm == ByPhone,
		"phones": len(phones), "cards": cards, "sms_patterns": cfg.SMSPatterns,
	}, nil
}

func answer(ctx context.Context, status int, data map[string]any) *web.Response {
	data["time"] = now(ctx)

	return web.JSON(data).WithStatus(status)
}
