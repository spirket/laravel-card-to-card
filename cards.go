package cardtocard

import (
	"context"
	"strconv"
	"time"

	"go.laravel.com/cache"
	"go.laravel.com/date"
	"go.laravel.com/db"
)

const (
	cardsCache = name + ".cards"
	// cardsCacheLife is short for a server whose cache another one can't
	// clear, as with the store "memory".
	cardsCacheLife = time.Minute
)

type storedCard struct {
	ID                                   int64
	Number, Holder, Bank, Account, Sheba string
	RemovedAt                            *int64
}

func (c storedCard) card() Card {
	return Card{strconv.FormatInt(c.ID, 10), c.Number, c.Holder, c.Bank, c.Account, c.Sheba}
}

func storedCards(ctx context.Context) *db.Query {
	return cardsTable(ctx).Select("id", "number", "holder", "bank", "account", "sheba", "removed_at")
}

// presentCard returns the card with the ID unless it was removed.
func presentCard(ctx context.Context, id string) *db.Query {
	row, err := strconv.ParseInt(id, 10, 64)
	if err != nil {
		row = 0 // no card has it
	}

	return storedCards(ctx).Where("id", "=", row).WhereNull("removed_at")
}

// cachedCards returns all cards, also the removed ones.
func cachedCards(ctx context.Context) ([]storedCard, error) {
	return cache.Remember(ctx, cardsCache, cardsCacheLife, func(ctx context.Context) ([]storedCard, error) {
		return storedCards(ctx).OrderBy("id").Get[storedCard](ctx)
	})
}

// forgetCards clears the cache, and again after the commit, because another
// request may have filled it with the old cards.
func forgetCards(ctx context.Context) error {
	forget := func(ctx context.Context) error { return cache.Forget(ctx, cardsCache) }
	if err := forget(ctx); err != nil {
		return err
	}

	return db.AfterCommit(within(ctx), func(context.Context) error { return forget(db.Outside(ctx)) })
}

// details returns what [ChangeCard] can change of a card.
func (c Card) details(ctx context.Context) db.Values {
	return db.Values{"holder": c.Holder, "bank": c.Bank, "account": c.Account, "sheba": c.Sheba, "updated_at": date.Now(ctx)}
}

// Cards returns the cards that customers pay to. They are cached for a minute,
// and a change with the functions here clears the cache.
func Cards(ctx context.Context) ([]Card, error) {
	rows, err := cachedCards(ctx)
	if err != nil {
		return nil, err
	}
	cards := []Card{}
	for _, row := range rows {
		if row.RemovedAt == nil {
			cards = append(cards, row.card())
		}
	}

	return cards, nil
}

// AddCard adds a card, or brings back one that was removed, and returns it with
// its ID. Customers see it when the bank's SMS of the card is chosen in the
// app. The error is a [*CardError] when something is wrong with the card.
func AddCard(ctx context.Context, card Card) (Card, error) {
	card = card.clean()
	if err := card.check(); err != nil {
		return Card{}, err
	}
	same := storedCards(ctx).Where("number", "=", card.Number)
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
		added, err := cardsTable(ctx).InsertOrIgnore(ctx, values)
		if err != nil {
			return Card{}, err
		}
		if added == 0 {
			return Card{}, &CardError{Field: "number", Taken: true}
		}
	}
	if err := forgetCards(ctx); err != nil {
		return Card{}, err
	}
	row, err := same.First[storedCard](ctx)

	return row.card(), err
}

// ChangeCard changes what is written of the card with this ID, and returns
// false when there is no such card. The number stays, because the phone knows
// the card by it: for another number, add another card. The error is a
// [*CardError] when something is wrong with the card.
func ChangeCard(ctx context.Context, card Card) (bool, error) {
	row, err := first[storedCard](ctx, presentCard(ctx, card.ID))
	if err != nil || row == nil {
		return false, err
	}
	card.Number = row.Number
	card = card.clean()
	if err := card.check(); err != nil {
		return false, err
	}
	if _, err := presentCard(ctx, card.ID).Update(ctx, card.details(ctx)); err != nil {
		return false, err
	}

	return true, forgetCards(ctx)
}

// RemoveCard takes a card away from new payments, and returns false when there
// is no such card. A deposit to it still confirms the payment that it was shown
// for.
func RemoveCard(ctx context.Context, id string) (bool, error) {
	changed, err := presentCard(ctx, id).Update(ctx, db.Values{"removed_at": now(ctx), "updated_at": date.Now(ctx)})
	if err != nil {
		return false, err
	}

	return changed == 1, forgetCards(ctx)
}

// knownCards returns the IDs of all cards, also of the removed ones, whose
// deposits may still come.
func knownCards(ctx context.Context) ([]string, error) {
	rows, err := cachedCards(ctx)
	ids := make([]string, len(rows))
	for i, row := range rows {
		ids[i] = row.card().ID
	}

	return ids, err
}
