package cardtocard

import (
	"cmp"
	"context"
	"errors"
	"net/http"
	"slices"
	"strings"
	"unicode/utf8"

	"go.laravel.com/auth"
	"go.laravel.com/middleware"
	"go.laravel.com/routing"
	"go.laravel.com/web"
)

// PaymentRoutes adds what the customer's page asks, by the payment's long token:
// GET /payments/{token}, and POST /payments/{token}/claim. They need no session
// and no CSRF token.
func PaymentRoutes(route *routing.Router) {
	route = route.Without(middleware.ValidateCSRFToken{})
	route.Get("/payments/{token}", showPayment)
	route.Post("/payments/{token}/claim", claimPayment)
}

func showPayment(r *web.Request) *web.Response {
	found, err := Payment(r, r.PathValue("token"))
	if err != nil {
		return web.Fail(err)
	}
	if found == nil {
		return web.Abort(http.StatusNotFound)
	}

	return web.JSON(found).WithHeader("Cache-Control", "no-store")
}

func claimPayment(r *web.Request) *web.Response {
	if err := Claim(r, r.PathValue("token")); err != nil {
		return web.Fail(err)
	}

	return showPayment(r)
}

// Routes adds a JSON API for the shop's manager: the cards, the phones, and the
// payments and deposits that wait for a decision. Call it in the application's web routes, with its own path
// and middleware:
//
//	cardtocard.Routes(route.Prefix("/admin/card-to-card").Middleware(auth.Authenticate{}, OnlyManagers{}))
//
// Everyone who can use it decides where the customers' money goes and can
// confirm payments, so auth.Authenticate alone isn't enough on a site whose
// customers sign in.
func Routes(route *routing.Router) {
	route.Get("/cards", listCards)
	route.Post("/cards", newCard)
	route.Put("/cards/{card}", changeCard)
	route.Delete("/cards/{card}", removeCard)
	route.Get("/payments", listPayments)
	route.Post("/payments/{payment}/confirm", confirmPayment)
	route.Get("/deposits", listDeposits)
	route.Post("/deposits/{deposit}/confirm", confirmDeposit).Where("deposit", routing.Number)
	route.Post("/deposits/{deposit}/reject", rejectDeposit).Where("deposit", routing.Number)
	route.Get("/phones", listPhones)
	route.Post("/phones", addPhone).Middleware(middleware.ThrottlePerMinute(10).WithBucket("card-to-card-pair"))
	route.Post("/iphones", addIPhone).Middleware(middleware.ThrottlePerMinute(10).WithBucket("card-to-card-pair"))
	route.Get("/phones/{phone}", phoneConnected).Where("phone", routing.Number)
	route.Delete("/phones/{phone}", cutPhone).Where("phone", routing.Number)
}

// managed is a second guard, for a site that forgot its own middleware. It
// can't know which users are managers.
func managed(r *web.Request, status int, then func() (any, error)) *web.Response {
	if !auth.Check(r) {
		return web.Abort(http.StatusForbidden)
	}
	value, err := then()
	var wrong *CardError
	if errors.As(err, &wrong) {
		value = map[string]any{"message": wrong.Error(), "field": wrong.Field, "taken": wrong.Taken}
		status, err = http.StatusUnprocessableEntity, nil
	}
	if err != nil {
		return web.Fail(err)
	}
	if answer, ok := value.(*web.Response); ok {
		return answer
	}
	response := web.JSON(value).WithHeader("Cache-Control", "no-store")
	response.Status = status

	return response
}

// removed answers to a DELETE.
func removed(done bool, err error) (any, error) {
	if !done {
		return web.Abort(http.StatusNotFound), err
	}

	return web.NoContent(), err
}

// decided answers to a decision, which somebody else may have made before.
func decided(done bool, err error) (any, error) {
	if !done {
		return web.JSON(map[string]string{"message": "It was already decided, or there is no such one."}).WithStatus(http.StatusConflict), err
	}

	return web.NoContent(), err
}

// listedCard is a card with whether a phone has its SMS: online, away, or none.
type listedCard struct {
	Card
	Phone string `json:"phone"`
}

func listed(ctx context.Context, cards ...Card) ([]listedCard, error) {
	phones, err := Phones(ctx)
	if err != nil {
		return nil, err
	}
	list := make([]listedCard, len(cards))
	for i, card := range cards {
		list[i] = listedCard{card, "none"}
		for _, phone := range phones {
			if !slices.Contains(phone.Cards, card.ID) {
				continue
			}
			if phone.Online {
				list[i].Phone = "online"

				break
			}
			list[i].Phone = "away"
		}
	}

	return list, nil
}

func listCards(r *web.Request) *web.Response {
	return managed(r, http.StatusOK, func() (any, error) {
		cards, err := Cards(r)
		if err != nil {
			return nil, err
		}
		list, err := listed(r, cards...)

		return map[string]any{"cards": list}, err
	})
}

func newCard(r *web.Request) *web.Response {
	return managed(r, http.StatusCreated, func() (any, error) {
		card, err := r.Bind[Card]()
		if err != nil {
			return nil, err
		}
		if card, err = AddCard(r, card); err != nil {
			return nil, err
		}
		list, err := listed(r, card)
		if err != nil {
			return nil, err
		}

		return list[0], nil
	})
}

func changeCard(r *web.Request) *web.Response {
	return managed(r, http.StatusOK, func() (any, error) {
		card, err := r.Bind[Card]()
		if err != nil {
			return nil, err
		}
		card.ID = r.PathValue("card")

		if done, err := ChangeCard(r, card); err != nil || !done {
			return web.Abort(http.StatusNotFound), err
		}
		cards, err := Cards(r)
		if err != nil {
			return nil, err
		}
		list, err := listed(r, slices.DeleteFunc(cards, func(one Card) bool { return one.ID != card.ID })...)
		if err != nil || len(list) == 0 { // somebody else removed it just now
			return web.Abort(http.StatusNotFound), err
		}

		return list[0], nil
	})
}

func removeCard(r *web.Request) *web.Response {
	return managed(r, http.StatusOK, func() (any, error) { return removed(RemoveCard(r, r.PathValue("card"))) })
}

func listPhones(r *web.Request) *web.Response {
	return managed(r, http.StatusOK, func() (any, error) {
		phones, err := Phones(r)

		return map[string]any{"phones": phones}, err
	})
}

// addPhone answers with the code. Only the answer to a POST has it, so that no
// browser or proxy keeps it.
func addPhone(r *web.Request) *web.Response {
	return managed(r, http.StatusCreated, func() (any, error) {
		asked, err := r.Bind[struct {
			Name string `json:"name"`
		}]()
		if err != nil {
			return nil, err
		}

		return Pair(r, cmp.Or(shortened(asked.Name, 50), "Phone"))
	})
}

// addIPhone answers with the key, as addPhone does with the code.
func addIPhone(r *web.Request) *web.Response {
	return managed(r, http.StatusCreated, func() (any, error) {
		asked, err := r.Bind[struct {
			Name string `json:"name"`
			Card string `json:"card"`
		}]()
		if err != nil {
			return nil, err
		}
		key, err := PairIPhone(r, asked.Card, cmp.Or(shortened(asked.Name, 50), "iPhone"))
		if errors.Is(err, ErrNoCard) {
			return web.JSON(map[string]string{"message": err.Error(), "field": "card"}).WithStatus(http.StatusUnprocessableEntity), nil
		}

		return key, err
	})
}

func phoneConnected(r *web.Request) *web.Response {
	return managed(r, http.StatusOK, func() (any, error) {
		id, err := r.PathInt("phone")
		if err != nil {
			return nil, err
		}
		connected, err := Connected(r, id)

		return map[string]bool{"connected": connected}, err
	})
}

func cutPhone(r *web.Request) *web.Response {
	return managed(r, http.StatusOK, func() (any, error) {
		id, err := r.PathInt("phone")
		if err != nil {
			return nil, err
		}

		return removed(Revoke(r, id))
	})
}

func listPayments(r *web.Request) *web.Response {
	return managed(r, http.StatusOK, func() (any, error) {
		list, err := Waiting(r)

		return map[string]any{"payments": list}, err
	})
}

func listDeposits(r *web.Request) *web.Response {
	return managed(r, http.StatusOK, func() (any, error) {
		status := DepositStatus(r.URL.Query().Get("status"))
		if status != "" && !status.known() {
			return web.JSON(map[string]string{"message": "no deposit has this status", "field": "status"}).WithStatus(http.StatusUnprocessableEntity), nil
		}
		list, err := Deposits(r, status)

		return map[string]any{"deposits": list}, err
	})
}

func confirmDeposit(r *web.Request) *web.Response {
	return managed(r, http.StatusOK, func() (any, error) {
		id, err := r.PathInt("deposit")
		if err != nil {
			return nil, err
		}
		asked, err := r.Bind[struct {
			Payment string `json:"payment"`
		}]()
		if err != nil {
			return nil, err
		}

		return decided(Confirm(r, id, Decision{PaymentID: asked.Payment, By: auth.ID(r)}))
	})
}

func rejectDeposit(r *web.Request) *web.Response {
	return managed(r, http.StatusOK, func() (any, error) {
		id, err := r.PathInt("deposit")
		if err != nil {
			return nil, err
		}
		asked, err := r.Bind[struct {
			Reason string `json:"reason"`
		}]()
		if err != nil {
			return nil, err
		}

		return decided(Reject(r, id, Decision{By: auth.ID(r), Reason: shortened(asked.Reason, 500)}))
	})
}

func confirmPayment(r *web.Request) *web.Response {
	return managed(r, http.StatusOK, func() (any, error) {
		return decided(ConfirmPayment(r, r.PathValue("payment"), auth.ID(r)))
	})
}

// shortened returns the text without the spaces around it, and not longer than
// most letters.
func shortened(text string, most int) string {
	text = strings.TrimSpace(text)
	if utf8.RuneCountInString(text) > most {
		text = string([]rune(text)[:most])
	}

	return text
}
