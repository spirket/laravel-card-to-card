package cardtocard

import (
	"net/http"
	"slices"
	"strconv"
	"strings"

	"go.laravel.com/number"
	"go.laravel.com/urls"
	"go.laravel.com/web"
)

func home(*web.Request) *web.Response { return web.JSON(map[string]int{name: 1}) }

// font returns one of the pages' own fonts, with only the letters that they
// need.
func font(r *web.Request) *web.Response {
	response := web.HTML(string(resource("fonts/" + r.PathValue("font"))))

	return response.WithHeader("Content-Type", "font/woff2").WithHeader("Cache-Control", "public, max-age=31536000, immutable")
}

// state is what the page asks for every few seconds.
type state struct {
	Paid        bool  `json:"paid"`
	Claimed     bool  `json:"claimed"`
	SecondsLeft int64 `json:"seconds_left"`
}

func (p payment) state(at int64) state {
	return state{p.Status == paid, p.ClaimedAt != nil, max(0, p.ExpiresAt-at)}
}

// pageCard is a card as the view card-to-card::pay gets it.
type pageCard struct {
	Card
	// The numbers in Persian digits, and the long ones in groups.
	Written, WrittenAccount, WrittenSheba string
}

// showPayment is the page where the customer sees the cards and the amount,
// and waits for the bank's SMS.
func showPayment(r *web.Request) *web.Response {
	row, err := first[payment](r, payments().Where("token", "=", r.PathValue("token")))
	if err != nil {
		return web.Fail(err)
	}
	if row == nil {
		return web.Abort(http.StatusNotFound)
	}
	cfg := from(r).config
	all, err := Cards(r)
	if err != nil {
		return web.Fail(err)
	}
	var cards []pageCard
	for _, card := range all {
		// A card that was removed after the payment started isn't shown.
		if slices.Contains(row.cards(), card.ID) {
			cards = append(cards, pageCard{card, persian(grouped(card.Number)), persian(card.Account), persian(grouped(card.Sheba))})
		}
	}
	if len(cards) == 0 {
		return web.Abort(http.StatusNotFound)
	}
	links := map[string]string{}
	for _, link := range []string{"status", "claim"} {
		if links[link], err = urls.Route(r, name+"."+link, "token", row.Token); err != nil {
			return web.Fail(err)
		}
	}
	amount := number.Format(row.Payable)
	same := samePart(number.Format(row.Amount), amount)

	return private(web.View(name+"::pay", map[string]any{
		"Shop": cfg.Shop, "Logo": cfg.Logo, "Cards": cards, "Several": len(cards) > 1,
		"Rials": row.Payable, "Tomans": persian(number.Format(row.Payable / 10)),
		"Same": persian(same), "Mark": persian(amount[len(same):]), "Length": len(amount),
		"Back": back(*row),
		"Page": map[string]any{"urls": links, "state": row.state(now(r)), "total": row.ExpiresAt - row.StartedAt},
	})).WithHeader("Referrer-Policy", "same-origin")
}

func paymentState(r *web.Request) *web.Response {
	row, err := first[payment](r, payments().Where("token", "=", r.PathValue("token")))
	if err != nil {
		return web.Fail(err)
	}
	if row == nil {
		return web.Abort(http.StatusNotFound)
	}

	return web.JSON(row.state(now(r))).WithHeader("Cache-Control", "no-store")
}

func claimPayment(r *web.Request) *web.Response {
	if err := claim(r, r.PathValue("token")); err != nil {
		return web.Fail(err)
	}

	return paymentState(r)
}

// samePart returns the start of the written amount that is the same as the
// order's. The digits after it make the payment known.
func samePart(ordered, written string) string {
	if len(ordered) != len(written) {
		return ""
	}
	end := 0
	for end < len(written) && ordered[end] == written[end] {
		end++
	}

	return written[:end]
}

// back returns the shop's own address, with the token by which Verify knows
// the payment.
func back(row payment) string {
	address, fragment, found := strings.Cut(row.CallbackURL, "#")
	mark := "?"
	if strings.Contains(address, "?") {
		mark = "&"
	}
	address += mark + name + "=" + row.Token
	if found {
		address += "#" + fragment
	}

	return address
}

// private keeps a page out of caches, search engines, and frames.
func private(response *web.Response) *web.Response {
	return response.WithHeader("Cache-Control", "no-store").WithHeader("X-Robots-Tag", "noindex").WithHeader("X-Frame-Options", "DENY")
}

var persianDigits = strings.NewReplacer("0", "۰", "1", "۱", "2", "۲", "3", "۳", "4", "۴", "5", "۵", "6", "۶", "7", "۷", "8", "۸", "9", "۹", ",", "٬")

func persian(text string) string { return persianDigits.Replace(text) }

// ago returns how long ago a phone spoke, in Persian.
func ago(seconds int64) string {
	minutes := max(0, seconds) / 60
	switch {
	case minutes < 1:
		return "همین حالا"
	case minutes < 60:
		return persian(strconv.FormatInt(minutes, 10)) + " دقیقه پیش"
	case minutes < 1440:
		return persian(strconv.FormatInt(minutes/60, 10)) + " ساعت پیش"
	}

	return persian(strconv.FormatInt(minutes/1440, 10)) + " روز پیش"
}
