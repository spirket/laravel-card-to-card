package cardtocard

import (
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

// Routes adds a JSON API for the shop's manager: GET and POST /cards, PUT and
// DELETE /cards/{card}, GET and POST /phones, and GET and DELETE
// /phones/{phone}. Call it in the application's web routes, with its own path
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
	route.Get("/phones", listPhones)
	route.Post("/phones", addPhone).Middleware(middleware.ThrottlePerMinute(10).WithBucket("card-to-card-pair"))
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
	response := web.JSON(value).WithHeader("Cache-Control", "no-store")
	response.Status = status

	return response
}

func done(value bool, err error) (any, error) { return map[string]bool{"done": value}, err }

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

		return done(ChangeCard(r, card))
	})
}

func removeCard(r *web.Request) *web.Response {
	return managed(r, http.StatusOK, func() (any, error) { return done(RemoveCard(r, r.PathValue("card"))) })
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
		phoneName := strings.TrimSpace(asked.Name)
		if utf8.RuneCountInString(phoneName) > 50 {
			phoneName = string([]rune(phoneName)[:50])
		}
		if phoneName == "" {
			phoneName = "Phone"
		}

		return Pair(r, phoneName)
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

		return done(Revoke(r, id))
	})
}
