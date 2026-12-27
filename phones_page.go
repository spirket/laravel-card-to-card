package cardtocard

import (
	"net/http"
	"strings"
	"unicode/utf8"

	"go.laravel.com/auth"
	"go.laravel.com/middleware"
	"go.laravel.com/routing"
	"go.laravel.com/web"
)

// PhonesPage adds the page where a manager connects phones and cuts them off.
// Call it in the application's web routes, with its own path and middleware:
//
//	cardtocard.PhonesPage(route.Prefix("/admin/phones").Middleware(auth.Authenticate{}, OnlyManagers{}))
//
// Everyone who can open it can confirm payments, so auth.Authenticate alone
// isn't enough on a site whose customers sign in.
func PhonesPage(route *routing.Router) {
	route.Get("/", listPhones).Name(name + ".phones")
	route.Post("/", addPhone).Middleware(middleware.ThrottlePerMinute(10).WithBucket("card-to-card-pair"))
	route.Get("/{phone}", phoneConnected).Where("phone", routing.Number)
	route.Delete("/{phone}", cutPhone).Where("phone", routing.Number)
}

// managed is a second guard, for a site that forgot its own middleware. It
// can't know which users are managers.
func managed(r *web.Request, then func() (any, error)) *web.Response {
	if !auth.Check(r) {
		return web.Abort(http.StatusForbidden)
	}
	value, err := then()
	if err != nil {
		return web.Fail(err)
	}

	return web.JSON(value).WithHeader("Cache-Control", "no-store")
}

// pagePhone is a phone as the page and its JSON show it.
type pagePhone struct {
	ID         int64  `json:"id"`
	Name       string `json:"name"`
	LastSeenAt int64  `json:"last_seen_at"`
	Online     bool   `json:"online"`
	Ago        string `json:"-"`
}

func listPhones(r *web.Request) *web.Response {
	list := []pagePhone{}
	response := managed(r, func() (any, error) {
		phones, err := Phones(r)
		for _, phone := range phones {
			at := phone.LastSeenAt.Unix()
			list = append(list, pagePhone{phone.ID, phone.Name, at, phone.Online, ago(now(r) - at)})
		}

		return map[string]any{"phones": list}, err
	})
	if response.Status >= http.StatusBadRequest || r.ExpectsJSON() {
		return response
	}
	cfg := from(r).config

	return private(web.View(name+"::phones", map[string]any{
		"Shop": cfg.Shop, "Logo": cfg.Logo, "Phones": list, "AppURL": cfg.AppURL, "Base": strings.TrimRight(r.URL.Path, "/"),
	}))
}

// addPhone answers with the code. Only the answer to a POST has it, so that no
// browser or proxy keeps it.
func addPhone(r *web.Request) *web.Response {
	response := managed(r, func() (any, error) {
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
	if response.Status < http.StatusBadRequest {
		response.Status = http.StatusCreated
	}

	return response
}

func phoneConnected(r *web.Request) *web.Response {
	return managed(r, func() (any, error) {
		id, err := r.PathInt("phone")
		if err != nil {
			return nil, err
		}
		connected, err := Connected(r, id)

		return map[string]bool{"connected": connected}, err
	})
}

func cutPhone(r *web.Request) *web.Response {
	return managed(r, func() (any, error) {
		id, err := r.PathInt("phone")
		if err != nil {
			return nil, err
		}
		done, err := Revoke(r, id)

		return map[string]bool{"done": done}, err
	})
}
