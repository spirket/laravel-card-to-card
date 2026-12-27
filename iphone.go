package cardtocard

import (
	"cmp"
	"context"
	"crypto/rand"
	"encoding/json"
	"errors"
	"io"
	"net/http"
	"slices"
	"strings"
	"time"

	"go.laravel.com/date"
	"go.laravel.com/db"
	"go.laravel.com/web"
)

const (
	keyLife = 24 * time.Hour
	// repeatedWithin is how many seconds the same text counts once, for an
	// iPhone with two automations that both send it.
	repeatedWithin = 600
	// lateWithin is how many seconds a message may come after the next one, and
	// still show that the next one is true.
	lateWithin = 600
	// mostApart is how many balances that don't follow are kept, and how many
	// deposits of each.
	mostApart = 20
)

// ErrNoCard is the error of [PairIPhone] for a card that isn't there.
var ErrNoCard = errors.New("no card has this ID")

// SMSKind is what a message that an iPhone sent was.
type SMSKind string

const (
	// SMSTest is a request without a text, which only tells that the Shortcut
	// reaches this site.
	SMSTest       SMSKind = "test"
	SMSDeposit    SMSKind = "deposit"
	SMSWithdrawal SMSKind = "withdrawal"
	// SMSOfAnotherAccount tells of another account of the same bank.
	SMSOfAnotherAccount SMSKind = "another_account"
	// SMSUnreadable looks like a deposit, but its amount can't be read. It needs
	// one of Config.SMSPatterns.
	SMSUnreadable SMSKind = "unreadable"
	// SMSRepeated came twice.
	SMSRepeated SMSKind = "repeated"
	// SMSOther isn't about money that moved.
	SMSOther SMSKind = "other"
)

// IPhoneKey is what connects one iPhone, which has no app but a Shortcut that
// sends the bank's SMS of one card. Whoever has the key can report deposits to
// that card, so show it only to the shop's manager.
type IPhoneKey struct {
	Phone int64 // for [Connected]
	// Address is where the Shortcut sends the SMS.
	Address string
	// Key is in each request of the Shortcut. Only its hash is stored, so it
	// can't be shown again.
	Key string
	// ExpiresAt is until when the first request must come. After that the key
	// works until [Revoke].
	ExpiresAt time.Time
}

// MarshalJSON writes the key as the JSON API has it.
func (k IPhoneKey) MarshalJSON() ([]byte, error) {
	return json.Marshal(map[string]any{"phone": k.Phone, "address": k.Address, "key": k.Key, "expires_at": k.ExpiresAt.Unix()})
}

// PairIPhone makes a key for an iPhone that gets the bank's SMS of a card. Each
// card has a key of its own. The error is [ErrNoCard] when no card has the ID.
func PairIPhone(ctx context.Context, card, phoneName string) (IPhoneKey, error) {
	address, err := phoneAddress(ctx, ".iphone")
	if err != nil {
		return IPhoneKey{}, err
	}
	cards, err := Cards(ctx)
	if err != nil {
		return IPhoneKey{}, err
	}
	if !slices.ContainsFunc(cards, func(one Card) bool { return one.ID == card }) {
		return IPhoneKey{}, ErrNoCard
	}
	ids, err := json.Marshal([]string{card})
	if err != nil {
		return IPhoneKey{}, err
	}
	key := rand.Text()
	at := date.Now(ctx)
	expires := at.Add(keyLife)
	id, err := devicesTable(ctx).InsertGetID(ctx, db.Values{
		"name": phoneName, "key_hash": hash(key), "code_expires_at": expires.Unix(), "cards": string(ids), "created_at": at, "updated_at": at,
	})

	return IPhoneKey{Phone: id, Address: address, Key: key, ExpiresAt: expires}, err
}

// answerIPhone takes one SMS. Wrong keys aren't counted, because nobody can
// guess one, and a refused SMS of the shop would be lost.
func answerIPhone(r *web.Request) *web.Response {
	body, err := io.ReadAll(r.Body)
	if err != nil {
		return web.Fail(err)
	}
	var sent struct {
		Key    text `json:"key"`
		Text   text `json:"text"`
		Sender text `json:"sender"`
	}
	if json.Unmarshal(body, &sent) != nil {
		return answer(r, http.StatusUnprocessableEntity, map[string]any{"error": "invalid"})
	}
	cfg, err := Settings(r)
	if err != nil {
		return web.Fail(err)
	}
	kind, status, err := hear(r, cfg, string(sent.Key), string(sent.Text), shortened(strings.ReplaceAll(string(sent.Sender), "\x00", ""), 50))
	if err != nil {
		return web.Fail(err)
	}
	if kind == "" {
		return answer(r, http.StatusUnauthorized, map[string]any{"error": "unauthorized"})
	}

	return answer(r, http.StatusOK, map[string]any{"sms": kind, "status": known(string(status))})
}

// text is a field that is empty when the Shortcut sends another type, such as
// null.
type text string

func (t *text) UnmarshalJSON(content []byte) error {
	var written string
	if json.Unmarshal(content, &written) == nil {
		*t = text(written)
	}

	return nil
}

// hear records what an iPhone sent. The kind is empty when no iPhone has the
// key, and the status is only of a deposit.
func hear(ctx context.Context, cfg Config, key, message, sender string) (kind SMSKind, status DepositStatus, err error) {
	cards, err := Cards(ctx)
	if err != nil {
		return "", "", err
	}
	var events []any
	err = db.TransactionWithAttempts(within(ctx), 3, func(ctx context.Context) error {
		kind, status, events = "", "", nil
		at := date.Now(ctx)
		mine := devicesTable(ctx).Where("key_hash", "=", hash(key)).WhereNull("revoked_at").
			WhereGroup(func(q *db.Query) *db.Query {
				return q.WhereNotNull("last_seen_at").OrWhere("code_expires_at", ">=", at.Unix())
			})
		// The change keeps the row for this transaction, so that two messages of
		// one moment follow each other.
		if _, err := mine.Update(ctx, db.Values{"last_seen_at": at.Unix(), "updated_at": at}); err != nil {
			return err
		}
		phone, err := first[device](ctx, devices(ctx).Where("key_hash", "=", hash(key)))
		if err != nil || phone == nil {
			return err
		}
		heard, err := phone.heard()
		if err != nil {
			return err
		}
		var its []string
		if err := json.Unmarshal([]byte(phone.Cards), &its); err != nil {
			return err
		}

		var sms *bankSMS
		if kind, sms = heard.sort(message, cfg.SMSPatterns, its[0], cards, at.Unix()); sms != nil {
			id := hash(message + "\n" + key + "\n" + at.String())
			follows, proven := heard.follow(*sms, id, at.Unix())
			if sms.deposit {
				var happened any
				status, happened, err = report{
					SMSID: id, Card: its[0], Sender: sender, Amount: *sms.amount,
					BalanceFollows: follows, ReceivedAt: at.Unix(), PayerCard: sms.payerCard, PayerName: sms.payerName,
				}.store(ctx, cfg, phone.ID)
				if err != nil {
					return err
				}
				events = append(events, happened)
			}
			for _, id := range proven {
				happened, err := prove(ctx, cfg, id)
				if err != nil {
					return err
				}
				events = append(events, happened)
			}
		}

		return heard.keep(ctx, phone.ID)
	})
	if err == nil {
		for _, happened := range events {
			tell(ctx, happened)
		}
	}

	return kind, status, err
}

// heard is what is kept of an iPhone's messages. The app for Android keeps the
// same on the phone.
type heard struct {
	Last SMSKind `json:"last"`
	// Texts has when each text of the last minutes came, by its hash.
	Texts map[string]int64 `json:"texts"`
	// Balance is that of the last message whose balance followed.
	Balance *int64 `json:"balance"`
	// Apart are the messages that don't follow from it, the newest last.
	Apart []apart `json:"apart"`
}

// apart is messages that follow each other, but not the balance. They begin with
// a forged message, with one that came too early, or with the first one after a
// message that never came.
type apart struct {
	Since    int64    `json:"since"`
	Before   int64    `json:"before"` // the balance that its first message was added to
	Balance  int64    `json:"balance"`
	Deposits []string `json:"deposits"` // their SMS IDs
}

func (d device) heard() (*heard, error) {
	h := &heard{}
	if d.Heard == nil {
		return h, nil
	}

	return h, json.Unmarshal([]byte(*d.Heard), h)
}

func (h *heard) keep(ctx context.Context, phone int64) error {
	content, err := json.Marshal(h)
	if err != nil {
		return err
	}
	_, err = devicesTable(ctx).Where("id", "=", phone).Update(ctx, db.Values{"heard": string(content)})

	return err
}

// sort returns what a message is, with what it says when money moved in the
// account of the card.
func (h *heard) sort(message string, patterns []string, id string, cards []Card, at int64) (SMSKind, *bankSMS) {
	if message == "" {
		h.Last = SMSTest

		return h.Last, nil
	}
	sms := readSMS(message, patterns)
	switch {
	case sms == nil && !mayBeDeposit(message):
		h.Last = SMSOther

		return h.Last, nil
	case sms == nil || sms.amount == nil || *sms.amount <= 0:
		h.Last = SMSUnreadable

		return h.Last, nil
	case !belongs(sms.account, id, cards):
		h.Last = SMSOfAnotherAccount

		return h.Last, nil
	}
	key := hash(message)[:16]
	for text, came := range h.Texts {
		if at-came >= repeatedWithin {
			delete(h.Texts, text)
		}
	}
	if _, repeated := h.Texts[key]; repeated {
		return SMSRepeated, nil
	}
	if h.Texts == nil {
		h.Texts = map[string]int64{}
	}
	h.Texts[key] = at
	h.Last = SMSWithdrawal
	if sms.deposit {
		h.Last = SMSDeposit
	}

	return h.Last, sms
}

// belongs reports whether an account that a message names is that of the card.
// Without a name, or while the card has no account, nobody can tell, so it is.
func belongs(account, id string, cards []Card) bool {
	i := slices.IndexFunc(cards, func(card Card) bool { return card.ID == id })
	if i < 0 || account == "" || cards[i].has(account) {
		return true
	}

	return cmp.Or(cards[i].Account, cards[i].Sheba) == "" && !slices.ContainsFunc(cards, func(card Card) bool { return card.has(account) })
}

// follow reports whether the balance is the one before it with the amount, or
// nil for the first message. Nobody can make a message that follows without
// knowing the balance. A balance that doesn't follow isn't trusted, and neither
// are those after it, until the message between them comes or a person confirms
// one of them. It returns also the deposits that this message shows to be true.
func (h *heard) follow(sms bankSMS, id string, at int64) (follows *bool, proven []string) {
	if h.Balance == nil {
		h.Balance = sms.balance

		return nil, nil
	}
	if sms.balance == nil {
		return new(false), nil
	}
	one := apart{Since: at, Before: *sms.balance + *sms.amount, Balance: *sms.balance}
	if sms.deposit {
		one.Before, one.Deposits = *sms.balance-*sms.amount, []string{id}
	}
	if one.Before == *h.Balance {
		h.Balance = &one.Balance

		return new(true), h.goOn(at)
	}
	if i := slices.IndexFunc(h.Apart, func(a apart) bool { return a.Balance == one.Before }); i >= 0 {
		one = h.Apart[i].then(one)
		h.Apart = slices.Delete(h.Apart, i, i+1)
	}
	if i := slices.IndexFunc(h.Apart, func(a apart) bool { return a.Before == one.Balance }); i >= 0 {
		one = one.then(h.Apart[i])
		h.Apart = slices.Delete(h.Apart, i, i+1)
	}
	h.Apart = append(h.Apart, one)
	h.Apart = h.Apart[max(0, len(h.Apart)-mostApart):]

	return new(false), nil
}

func (a apart) then(next apart) apart {
	deposits := slices.Concat(a.Deposits, next.Deposits)

	return apart{min(a.Since, next.Since), a.Before, next.Balance, deposits[max(0, len(deposits)-mostApart):]}
}

// goOn takes the messages that came before the one that they follow, and returns
// their deposits.
func (h *heard) goOn(at int64) (proven []string) {
	for {
		i := slices.IndexFunc(h.Apart, func(a apart) bool { return a.Before == *h.Balance && at-a.Since < lateWithin })
		if i < 0 {
			return proven
		}
		next := h.Apart[i]
		h.Balance, proven = &next.Balance, append(proven, next.Deposits...)
		h.Apart = slices.Delete(h.Apart, i, i+1)
	}
}

// trust goes on from the balance of a deposit that a person confirmed.
func trust(ctx context.Context, deposit storedDeposit) error {
	phone, err := first[device](ctx, devices(ctx).Where("id", "=", deposit.DeviceID).WhereNotNull("key_hash").LockForUpdate())
	if err != nil || phone == nil {
		return err
	}
	h, err := phone.heard()
	if err != nil {
		return err
	}
	i := slices.IndexFunc(h.Apart, func(a apart) bool { return slices.Contains(a.Deposits, deposit.SMSID) })
	if i < 0 {
		return nil
	}
	h.Balance = new(h.Apart[i].Balance)
	h.Apart = slices.Delete(h.Apart, i, i+1)
	h.goOn(now(ctx))

	return h.keep(ctx, phone.ID)
}
