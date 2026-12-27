package cardtocard

import (
	"context"
	"crypto/rand"
	"encoding/json"
	mathrand "math/rand/v2"
	"slices"
	"strconv"
	"time"

	laravel "go.laravel.com"
	"go.laravel.com/date"
	"go.laravel.com/db"
	"go.laravel.com/event"

	pardakht "github.com/spirket/laravel-pardakht"
)

const (
	// clock is how much earlier than the payment a deposit's time may be, for
	// clocks that differ.
	clock = 60
	// claimLife is how long a payment that the customer says they paid waits
	// for a person.
	claimLife = 86400
	// lateLife is for how long an amount isn't used again, while there are
	// others.
	lateLife = 3 * 86400
)

// PaymentConfirmed is the event of a payment whose money arrived. The customer
// may have closed the page, so verify the payment and deliver the order in its
// listener too.
type PaymentConfirmed struct {
	// PaymentID is the ID that the application gave the payment.
	PaymentID string
	Gateway   string
	// ByHand tells that a person confirmed it, and not the SMS alone.
	ByHand bool
}

// DepositNeedsReview is the event of a deposit that didn't confirm a payment
// by itself. A person can do it in the app.
type DepositNeedsReview struct {
	DepositID int64
	Card      string
	Amount    pardakht.Money
	// PaymentID is the payment that waits for this amount, if there is one.
	PaymentID string
}

// What became of a deposit.
const (
	matched   = "matched"   // it paid a payment
	unmatched = "unmatched" // no payment waits for this amount
	review    = "review"    // a payment waits for it, but a person must confirm it
	held      = "held"      // another shop of the phone has the same card, so the app decides whose it is
	dismissed = "dismissed" // a person said that it isn't for a payment
)

// The statuses of a payment.
const (
	pending = "pending"
	paid    = "paid"
)

type payment struct {
	ID            int64
	Token         string
	PaymentID     string
	Gateway       string
	Card          string
	Cards         string
	Amount        int64
	Payable       int64
	CallbackURL   string `db:"callback_url"`
	Status        string
	StartedAt     int64
	ExpiresAt     int64
	ReservedUntil int64
	ClaimedAt     *int64
	PaidAt        *int64
}

// cards returns the cards that the customer may pay to.
func (p payment) cards() (cards []string) {
	_ = json.Unmarshal([]byte(p.Cards), &cards) // reserve wrote it

	return cards
}

type storedDeposit struct {
	ID         int64
	SMSID      string `db:"sms_id"`
	Card       string
	Amount     int64
	Status     string
	PaymentRow *int64 `db:"card_to_card_payment_id"`
	ReceivedAt int64
}

func payments() *db.Query {
	return db.Table("card_to_card_payments").Select("id", "token", "payment_id", "gateway", "card", "cards", "amount", "payable",
		"callback_url", "status", "started_at", "expires_at", "reserved_until", "claimed_at", "paid_at")
}

func deposits() *db.Query {
	return db.Table("card_to_card_deposits").Select("id", "sms_id", "card", "amount", "status", "card_to_card_payment_id", "received_at")
}

func openDeposits() *db.Query {
	return deposits().WhereIn("status", []string{unmatched, review, held})
}

// first returns the first row, or nil when there is none.
func first[T any](ctx context.Context, query *db.Query) (*T, error) {
	row, err := query.First[T](ctx)
	if db.IsNotFound(err) {
		return nil, nil
	}
	if err != nil {
		return nil, err
	}

	return &row, nil
}

// Ready reports whether a card has a connected phone, so that a payment can
// start.
func Ready(ctx context.Context) (bool, error) {
	cards, err := connectedCards(ctx)

	return len(cards) > 0, err
}

// reserve starts a payment with an amount that no other payment has had in the
// last minutes, whichever card the customer pays to. It is always more than
// the order's, never less.
func reserve(ctx context.Context, order pardakht.Order) (payment, error) {
	cfg := from(ctx).config
	exists, err := payments().Where("gateway", "=", name).Where("payment_id", "=", order.ID).Exists(ctx)
	if err != nil {
		return payment{}, err
	}
	if exists {
		return payment{}, pardakht.Fail(pardakht.DuplicateOrder, "", "")
	}
	cards, err := connectedCards(ctx)
	if err != nil {
		return payment{}, err
	}
	if len(cards) == 0 {
		return payment{}, pardakht.Fail(pardakht.GatewayUnreachable, "", "no phone is connected")
	}
	at := date.Now(ctx)
	payable, err := uniqueAmount(ctx, order.Amount.Rial(), at.Unix())
	if err != nil {
		return payment{}, err
	}
	ids, err := json.Marshal(cards)
	if err != nil {
		return payment{}, err
	}
	row := payment{
		Token: rand.Text() + rand.Text(), Payable: payable, ExpiresAt: at.Unix() + seconds(cfg.PayFor),
	}
	err = db.Table("card_to_card_payments").Insert(ctx, db.Values{
		"token": row.Token, "payment_id": order.ID, "gateway": name, "card": cards[0], "cards": string(ids),
		"amount": order.Amount.Rial(), "payable": payable, "callback_url": order.CallbackURL, "status": pending,
		"started_at": at.Unix(), "expires_at": row.ExpiresAt, "reserved_until": at.Unix() + seconds(cfg.ReserveFor),
		"created_at": at, "updated_at": at,
	})
	if db.IsUniqueViolation(err) { // the same order at the same time
		return payment{}, pardakht.Fail(pardakht.DuplicateOrder, "", "")
	}

	return row, err
}

// uniqueAmount takes an amount of 1 to MaxExtra tomans more than the order's.
func uniqueAmount(ctx context.Context, amount, at int64) (int64, error) {
	cfg := from(ctx).config
	most := amount + int64(cfg.MaxExtra)*10
	amounts := db.Table("card_to_card_amounts")
	used := amounts.WhereBetween("payable", amount, most)
	taken, err := used.Where("reserved_until", ">=", at).Pluck[int64](ctx, "payable")
	if err != nil {
		return 0, err
	}
	// The amounts of the last days come after the others, because a transfer to
	// a Sheba can take hours, and it must not pay for somebody else's order.
	late, err := used.Where("reserved_until", ">=", at-lateLife).Pluck[int64](ctx, "payable")
	if err != nil {
		return 0, err
	}
	var free, again []int64
	for payable := amount + 10; payable <= most; payable += 10 {
		// People round to hundreds of tomans, so such an amount could be
		// another person's transfer.
		if !slices.Contains(taken, payable) && (payable%1000 != 0 || cfg.MaxExtra < 100) {
			if slices.Contains(late, payable) {
				again = append(again, payable)
			} else {
				free = append(free, payable)
			}
		}
	}
	for _, amounts := range [][]int64{free, again} {
		mathrand.Shuffle(len(amounts), func(i, j int) { amounts[i], amounts[j] = amounts[j], amounts[i] })
	}
	for _, payable := range slices.Concat(free, again) {
		until := at + seconds(cfg.ReserveFor)
		took, err := amounts.InsertOrIgnore(ctx, db.Values{"payable": payable, "reserved_until": until})
		if err == nil && took == 0 {
			took, err = amounts.Where("payable", "=", payable).Where("reserved_until", "<", at).Update(ctx, db.Values{"reserved_until": until})
		}
		if err != nil {
			return 0, err
		}
		if took == 1 {
			return payable, nil
		}
	}

	return 0, pardakht.Fail(pardakht.TooManyRequests, "", "every amount near this one is taken for some minutes")
}

// check returns the payment as paid, or why it isn't.
func check(ctx context.Context, asked pardakht.Payment) (pardakht.Payment, error) {
	row, err := first[payment](ctx, payments().Where("token", "=", asked.Token))
	switch {
	case err != nil:
		return asked, err
	case row == nil || row.PaymentID != asked.ID:
		return asked, pardakht.Fail(pardakht.PaymentNotFound, "", "")
	case row.Amount != asked.Amount.Rial():
		return asked, pardakht.Fail(pardakht.AmountMismatch, "", "the payment is of "+strconv.FormatInt(row.Amount, 10))
	case row.Status == paid:
		asked.Status, asked.TrackingCode = pardakht.StatusPaid, strconv.FormatInt(100000+row.ID, 10)

		return asked, nil
	}
	open, err := undecided(ctx, *row)
	if err != nil {
		return asked, err
	}
	if open {
		return asked, pardakht.Fail(pardakht.InProgress, "", "")
	}

	return asked, pardakht.Fail(pardakht.NotPaid, "", "")
}

// undecided reports whether the money of a pending payment may still come, or
// came and waits for a person.
func undecided(ctx context.Context, row payment) (bool, error) {
	at := now(ctx)
	if at <= row.ReservedUntil || (row.ClaimedAt != nil && at <= *row.ClaimedAt+claimLife) {
		return true, nil
	}
	waits, err := openDeposits().Where("card_to_card_payment_id", "=", row.ID).Exists(ctx)
	if err != nil || waits {
		return waits, err
	}
	// A phone that was offline may still bring the deposit.
	phones, err := Phones(ctx)
	if err != nil {
		return false, err
	}
	for _, card := range row.cards() {
		heard := slices.ContainsFunc(phones, func(phone Phone) bool {
			return phone.LastSeenAt.Unix() > row.ReservedUntil && slices.Contains(phone.Cards, card)
		})
		if !heard {
			return at <= row.ReservedUntil+claimLife, nil
		}
	}

	return false, nil
}

// claim notes that the customer says they paid, which brings the payment to
// the top of the app's list.
func claim(ctx context.Context, token string) error {
	at := date.Now(ctx)
	_, err := db.Table("card_to_card_payments").Where("token", "=", token).Where("status", "=", pending).WhereNull("claimed_at").
		Update(ctx, db.Values{"claimed_at": at.Unix(), "updated_at": at})

	return err
}

// deposit is what a phone read in an SMS.
type deposit struct {
	SMSID          string `json:"sms_id"`
	Card           string `json:"card"`
	Sender         string `json:"sender"`
	Amount         int64  `json:"amount"`
	BalanceFollows *bool  `json:"balance_follows"`
	ReceivedAt     int64  `json:"received_at"`
	// Hold only finds the payment, and leaves it to settle.
	Hold bool `json:"hold"`
}

// add records a deposit that a phone read, confirms the payment that has its
// amount, and returns what became of it. The same SMS changes nothing the
// second time.
func (d deposit) add(ctx context.Context, phone int64) (string, error) {
	cfg := from(ctx).config
	var happened any
	status, err := db.TransactionValueWithAttempts(ctx, 3, func(ctx context.Context) (string, error) {
		happened = nil
		at := date.Now(ctx)
		added, err := db.Table("card_to_card_deposits").InsertOrIgnore(ctx, db.Values{
			"device_id": phone, "sms_id": d.SMSID, "card": d.Card, "sender": d.Sender, "amount": d.Amount,
			"balance_follows": d.BalanceFollows, "status": unmatched, "received_at": d.ReceivedAt, "created_at": at, "updated_at": at,
		})
		if err != nil {
			return "", err
		}
		row, err := deposits().Where("sms_id", "=", d.SMSID).First[storedDeposit](ctx)
		if err != nil || added == 0 {
			return row.Status, err
		}

		found, err := payments().Where("payable", "=", d.Amount).Where("status", "=", pending).
			Where("started_at", "<=", d.ReceivedAt+clock).Where("reserved_until", ">=", d.ReceivedAt).Get[payment](ctx)
		if err != nil {
			return "", err
		}
		found = slices.DeleteFunc(found, func(row payment) bool { return !slices.Contains(row.cards(), d.Card) })
		needsReview := DepositNeedsReview{DepositID: row.ID, Card: d.Card, Amount: pardakht.Rial(d.Amount)}
		if len(found) == 0 {
			happened = needsReview

			return unmatched, nil
		}

		update := db.Values{"status": review, "updated_at": at}
		if len(found) == 1 {
			needsReview.PaymentID, update["card_to_card_payment_id"] = found[0].PaymentID, found[0].ID
			trusted, err := Automatic(ctx)
			if err != nil {
				return "", err
			}
			trusted = trusted && (!cfg.CheckBalance || d.BalanceFollows == nil || *d.BalanceFollows) &&
				(cfg.ReviewAbove.Rial() == 0 || d.Amount < cfg.ReviewAbove.Rial())
			if trusted && d.Hold {
				update["status"] = held
				_, err = db.Table("card_to_card_deposits").Where("id", "=", row.ID).Update(ctx, update)

				return held, err
			}
			if trusted {
				done, err := pay(ctx, found[0], &row)
				if err != nil {
					return "", err
				}
				if done {
					happened = PaymentConfirmed{PaymentID: found[0].PaymentID, Gateway: found[0].Gateway}

					return matched, nil
				}
			}
		}
		happened = needsReview
		_, err = db.Table("card_to_card_deposits").Where("id", "=", row.ID).Update(ctx, update)

		return review, err
	})
	if err == nil {
		tell(ctx, happened)
	}

	return status, err
}

// settle pays the payment that a deposit with Hold left open.
func settle(ctx context.Context, smsID string) (bool, error) {
	return confirmed(ctx, func(ctx context.Context) (*payment, *storedDeposit, error) {
		row, err := first[storedDeposit](ctx, openDeposits().Where("sms_id", "=", smsID).LockForUpdate())
		if err != nil || row == nil || row.Status != held || row.PaymentRow == nil {
			return nil, nil, err
		}
		automatic, err := Automatic(ctx)
		if err != nil || !automatic {
			return nil, nil, err
		}
		found, err := first[payment](ctx, payments().Where("id", "=", *row.PaymentRow))

		return found, row, err
	}, false)
}

// notOurs says that the money of a deposit with Hold was for another shop.
func notOurs(ctx context.Context, smsID string) (bool, error) {
	return dismiss(ctx, openDeposits().Where("sms_id", "=", smsID))
}

// confirm confirms a payment by hand, with the deposit that paid it when there
// is one. It returns false when either was already used.
func confirm(ctx context.Context, paymentRow int64, depositRow *int64) (bool, error) {
	return confirmed(ctx, func(ctx context.Context) (*payment, *storedDeposit, error) {
		var row *storedDeposit
		if depositRow != nil {
			var err error
			if row, err = first[storedDeposit](ctx, openDeposits().Where("id", "=", *depositRow).LockForUpdate()); err != nil || row == nil {
				return nil, nil, err
			}
		}
		found, err := first[payment](ctx, payments().Where("id", "=", paymentRow))

		return found, row, err
	}, true)
}

// confirmed pays the payment that find returns, in one transaction.
func confirmed(ctx context.Context, find func(ctx context.Context) (*payment, *storedDeposit, error), byHand bool) (bool, error) {
	var happened any
	done, err := db.TransactionValueWithAttempts(ctx, 3, func(ctx context.Context) (bool, error) {
		happened = nil
		found, row, err := find(ctx)
		if err != nil || found == nil {
			return false, err
		}
		done, err := pay(ctx, *found, row)
		if done {
			happened = PaymentConfirmed{PaymentID: found.PaymentID, Gateway: found.Gateway, ByHand: byHand}
		}

		return done, err
	})
	if err == nil {
		tell(ctx, happened)
	}

	return done, err
}

// dismiss says that a deposit isn't for a payment.
func dismiss(ctx context.Context, deposit *db.Query) (bool, error) {
	changed, err := deposit.Update(ctx, db.Values{"status": dismissed, "updated_at": date.Now(ctx)})

	return changed == 1, err
}

// pay pays a payment once, whoever asks at the same time.
func pay(ctx context.Context, row payment, by *storedDeposit) (bool, error) {
	at := date.Now(ctx)
	values := db.Values{"status": paid, "paid_at": at.Unix(), "updated_at": at}
	if by != nil {
		values["card"] = by.Card
	}
	changed, err := db.Table("card_to_card_payments").Where("id", "=", row.ID).Where("status", "=", pending).Update(ctx, values)
	if err != nil || changed != 1 {
		return false, err
	}
	if by != nil {
		_, err = db.Table("card_to_card_deposits").Where("id", "=", by.ID).
			Update(ctx, db.Values{"status": matched, "card_to_card_payment_id": row.ID, "updated_at": at})
	}

	return err == nil, err
}

// tell dispatches an event. A listener that fails must not make the phone send
// the deposit again, and a phone that hangs up must not stop the listeners.
func tell(ctx context.Context, happened any) {
	if happened == nil {
		return
	}
	ctx = context.WithoutCancel(ctx)
	if err := event.Dispatch(ctx, happened); err != nil {
		laravel.Report(ctx, err)
	}
}

// Automatic reports whether a deposit confirms its payment by itself. The shop
// turns it off and on in the app.
func Automatic(ctx context.Context) (bool, error) {
	off, err := db.Table("card_to_card_options").Where("name", "=", "automatic").Where("value", "=", "0").Exists(ctx)

	return !off, err
}

// SetAutomatic turns the automatic confirmation on or off.
func SetAutomatic(ctx context.Context, on bool) error {
	value := "0"
	if on {
		value = "1"
	}

	return db.Table("card_to_card_options").UpdateOrInsert(ctx, db.Values{"name": "automatic"}, db.Values{"value": value})
}

type inboxPayment struct {
	ID        int64    `json:"id"`
	Order     string   `json:"order"`
	Card      string   `json:"card"`
	Cards     []string `json:"cards"`
	Amount    int64    `json:"amount"`
	Payable   int64    `json:"payable"`
	StartedAt int64    `json:"started_at"`
	ExpiresAt int64    `json:"expires_at"`
	Claimed   bool     `json:"claimed"`
	PaidAt    *int64   `json:"paid_at"`
}

type inboxDeposit struct {
	ID         int64  `json:"id"`
	Card       string `json:"card"`
	Amount     int64  `json:"amount"`
	ReceivedAt int64  `json:"received_at"`
	SMSID      string `json:"sms_id"`
	Review     bool   `json:"review"`
	Payment    *int64 `json:"payment"`
}

// inbox returns what the app shows: the deposits and payments that wait for a
// person, and the last payments.
func inbox(ctx context.Context) (map[string]any, error) {
	day := int64((24 * time.Hour).Seconds())
	open, err := openDeposits().Where("received_at", ">=", now(ctx)-3*day).OrderByDesc("received_at").Limit(50).Get[storedDeposit](ctx)
	if err != nil {
		return nil, err
	}
	waiting, err := payments().Where("status", "=", pending).Where("started_at", ">=", now(ctx)-day).
		OrderByRaw("case when claimed_at is null then 1 else 0 end").OrderByDesc("started_at").Limit(50).Get[payment](ctx)
	if err != nil {
		return nil, err
	}
	last, err := payments().Where("status", "=", paid).OrderByDesc("paid_at").Limit(20).Get[payment](ctx)
	if err != nil {
		return nil, err
	}
	list := []inboxDeposit{}
	for _, row := range open {
		list = append(list, inboxDeposit{row.ID, row.Card, row.Amount, row.ReceivedAt, row.SMSID, row.Status != unmatched, row.PaymentRow})
	}
	show := func(rows []payment) []inboxPayment {
		list := []inboxPayment{}
		for _, row := range rows {
			list = append(list, inboxPayment{
				row.ID, row.PaymentID, row.Card, row.cards(), row.Amount, row.Payable,
				row.StartedAt, row.ExpiresAt, row.ClaimedAt != nil, row.PaidAt,
			})
		}

		return list
	}

	return map[string]any{"deposits": list, "waiting": show(waiting), "paid": show(last)}, nil
}

// connectedCards returns the cards that have a phone which spoke lately, in
// the order of [Cards].
func connectedCards(ctx context.Context) ([]string, error) {
	phones, err := Phones(ctx)
	if err != nil {
		return nil, err
	}
	all, err := Cards(ctx)
	if err != nil {
		return nil, err
	}
	var cards []string
	for _, card := range all {
		if slices.ContainsFunc(phones, func(phone Phone) bool { return phone.Online && slices.Contains(phone.Cards, card.ID) }) {
			cards = append(cards, card.ID)
		}
	}

	return cards, nil
}
