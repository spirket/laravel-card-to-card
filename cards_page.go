package cardtocard

import (
	"context"
	"errors"
	"net/http"
	"slices"
	"strings"

	"go.laravel.com/routing"
	"go.laravel.com/web"
)

// CardsPage adds the page where a manager adds cards and removes them. Call it
// in the application's web routes, with its own path and middleware:
//
//	cardtocard.CardsPage(route.Prefix("/admin/cards").Middleware(auth.Authenticate{}, OnlyManagers{}))
//
// Everyone who can open it decides where the customers' money goes, so
// auth.Authenticate alone isn't enough on a site whose customers sign in.
func CardsPage(route *routing.Router) {
	route.Get("/", listCards).Name(name + ".cards")
	route.Post("/", newCard)
	route.Put("/{card}", changeCard)
	route.Delete("/{card}", removeCard)
}

// listedCard is a card as the page and its JSON show it.
type listedCard struct {
	ID         string `json:"id"`
	Number     string `json:"number"`
	Holder     string `json:"holder"`
	Bank       string `json:"bank"`
	Account    string `json:"account"`
	Sheba      string `json:"sheba"`
	Changeable bool   `json:"changeable"`
	Phone      string `json:"phone"` // online, away, or none
	Written    string `json:"-"`
}

func listed(ctx context.Context, cards ...Card) ([]listedCard, error) {
	phones, err := Phones(ctx)
	if err != nil {
		return nil, err
	}
	list := []listedCard{}
	for _, card := range cards {
		phone := "none"
		for _, one := range phones {
			if slices.Contains(one.Cards, card.ID) && phone != "online" {
				phone = "away"
				if one.Online {
					phone = "online"
				}
			}
		}
		list = append(list, listedCard{
			card.ID, card.Number, card.Holder, card.Bank, card.Account, card.Sheba, changeable(card.ID), phone, persian(grouped(card.Number)),
		})
	}

	return list, nil
}

func listCards(r *web.Request) *web.Response {
	var list []listedCard
	response := managed(r, func() (any, error) {
		cards, err := Cards(r)
		if err != nil {
			return nil, err
		}
		list, err = listed(r, cards...)

		return map[string]any{"cards": list}, err
	})
	if response.Status >= http.StatusBadRequest || r.ExpectsJSON() {
		return response
	}
	cfg := from(r).config

	return private(web.View(name+"::cards", map[string]any{
		"Shop": cfg.Shop, "Logo": cfg.Logo, "Cards": list, "Base": strings.TrimRight(r.URL.Path, "/"),
	}))
}

// checked answers with what is wrong with the card that the manager wrote.
func checked(r *web.Request, then func(Card) (any, error)) *web.Response {
	var wrong *CardError
	response := managed(r, func() (any, error) {
		asked, err := r.Bind[struct {
			Number  string `json:"number"`
			Holder  string `json:"holder"`
			Bank    string `json:"bank"`
			Account string `json:"account"`
			Sheba   string `json:"sheba"`
		}]()
		if err != nil {
			return nil, err
		}
		result, err := then(Card{Number: asked.Number, Holder: asked.Holder, Bank: asked.Bank, Account: asked.Account, Sheba: asked.Sheba})
		if errors.As(err, &wrong) {
			return wrong, nil
		}

		return result, err
	})
	if wrong != nil {
		response.Status = http.StatusUnprocessableEntity
	}

	return response
}

func newCard(r *web.Request) *web.Response {
	response := checked(r, func(card Card) (any, error) {
		added, err := AddCard(r, card)
		if err != nil {
			return nil, err
		}
		list, err := listed(r, added)
		if err != nil {
			return nil, err
		}

		return list[0], nil
	})
	if response.Status < http.StatusBadRequest {
		response.Status = http.StatusCreated
	}

	return response
}

func changeCard(r *web.Request) *web.Response {
	return checked(r, func(card Card) (any, error) {
		card.ID = r.PathValue("card")
		done, err := ChangeCard(r, card)

		return map[string]bool{"done": done}, err
	})
}

func removeCard(r *web.Request) *web.Response {
	return managed(r, func() (any, error) {
		done, err := RemoveCard(r, r.PathValue("card"))

		return map[string]bool{"done": done}, err
	})
}
