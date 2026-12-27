package cardtocard

import (
	"context"
	"slices"
	"strconv"
	"strings"

	"go.laravel.com/date"
	"go.laravel.com/db"
)

// ours is what the IDs of the manager's cards start with.
const ours = "panel-"

type storedCard struct {
	ID                                   int64
	Number, Holder, Bank, Account, Sheba string
}

func (c storedCard) card() Card {
	return Card{ours + strconv.FormatInt(c.ID, 10), c.Number, c.Holder, c.Bank, c.Account, c.Sheba}
}

func storedCards() *db.Query {
	return db.Table("card_to_card_cards").Select("id", "number", "holder", "bank", "account", "sheba")
}

// managerCard returns the card with the ID if the manager has it.
func managerCard(id string) *db.Query {
	row, err := strconv.ParseInt(strings.TrimPrefix(id, ours), 10, 64)
	if err != nil || !changeable(id) {
		row = 0 // no card has it
	}

	return storedCards().Where("id", "=", row).WhereNull("removed_at")
}

// changeable reports whether the manager added the card, and so can change and
// remove it.
func changeable(id string) bool { return strings.HasPrefix(id, ours) }

// details returns what [ChangeCard] can change of a card.
func (c Card) details(ctx context.Context) db.Values {
	return db.Values{"holder": c.Holder, "bank": c.Bank, "account": c.Account, "sheba": c.Sheba, "updated_at": date.Now(ctx)}
}

// Cards returns the cards that customers pay to: those of the settings, and
// then those that the manager added.
func Cards(ctx context.Context) ([]Card, error) {
	rows, err := storedCards().WhereNull("removed_at").OrderBy("id").Get[storedCard](ctx)
	if err != nil {
		return nil, err
	}
	cards := slices.Clone(from(ctx).config.Cards)
	for _, row := range rows {
		if !hasNumber(from(ctx).config.Cards, row.Number) {
			cards = append(cards, row.card())
		}
	}

	return cards, nil
}

func hasNumber(cards []Card, number string) bool {
	return slices.ContainsFunc(cards, func(card Card) bool { return card.Number == number })
}

// AddCard adds a card, or brings back one that was removed, and returns it with
// its new ID. Customers see it when the bank's SMS of the card is chosen in the
// app. The error is a [*CardError] when something is wrong with the card.
func AddCard(ctx context.Context, card Card) (Card, error) {
	card = card.clean()
	if err := card.check(); err != nil {
		return Card{}, err
	}
	if hasNumber(from(ctx).config.Cards, card.Number) {
		return Card{}, &CardError{Field: "number", Taken: true}
	}
	same := storedCards().Where("number", "=", card.Number)
	// The same ID again, because the phone may still have the SMS that was
	// chosen for it.
	values := card.details(ctx)
	values["removed_at"] = nil
	changed, err := same.WhereNotNull("removed_at").Update(ctx, values)
	if err != nil {
		return Card{}, err
	}
	if changed == 0 {
		values["number"], values["created_at"] = card.Number, date.Now(ctx)
		added, err := db.Table("card_to_card_cards").InsertOrIgnore(ctx, values)
		if err != nil {
			return Card{}, err
		}
		if added == 0 {
			return Card{}, &CardError{Field: "number", Taken: true}
		}
	}
	row, err := same.First[storedCard](ctx)

	return row.card(), err
}

// ChangeCard changes what is written of the card with this ID, and returns
// false when the manager has no such card. The number stays, because the phone
// knows the card by it: for another number, add another card. The error is a
// [*CardError] when something is wrong with the card.
func ChangeCard(ctx context.Context, card Card) (bool, error) {
	row, err := first[storedCard](ctx, managerCard(card.ID))
	if err != nil || row == nil {
		return false, err
	}
	card.Number = row.Number
	card = card.clean()
	if err := card.check(); err != nil {
		return false, err
	}
	_, err = managerCard(card.ID).Update(ctx, card.details(ctx))

	return err == nil, err
}

// RemoveCard takes a card of the manager away from new payments, and returns
// false when there is no such card. A deposit to it still confirms the payment
// that it was shown for.
func RemoveCard(ctx context.Context, id string) (bool, error) {
	changed, err := managerCard(id).Update(ctx, db.Values{"removed_at": now(ctx), "updated_at": date.Now(ctx)})

	return changed == 1, err
}

// knownCards returns the IDs of all cards, also of the removed ones, whose
// deposits may still come.
func knownCards(ctx context.Context) ([]string, error) {
	rows, err := db.Table("card_to_card_cards").OrderBy("id").Pluck[int64](ctx, "id")
	if err != nil {
		return nil, err
	}
	var ids []string
	for _, card := range from(ctx).config.Cards {
		ids = append(ids, card.ID)
	}
	for _, row := range rows {
		ids = append(ids, ours+strconv.FormatInt(row, 10))
	}

	return ids, nil
}
