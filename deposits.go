package cardtocard

import (
	"cmp"
	"context"
	"encoding/json"
	"slices"
	"time"

	laravel "go.laravel.com"
	"go.laravel.com/date"
	"go.laravel.com/db"
	"go.laravel.com/event"

	pardakht "github.com/spirket/laravel-pardakht"
)

// DepositMatched is the event of a deposit that has the amount of one payment,
// when Config.Confirm is [ByApplication]. Nothing is paid until the application
// calls [Confirm] with the deposit's ID, or [Reject].
type DepositMatched struct {
	Deposit Deposit
	// PaymentID is the ID that the application gave the payment.
	PaymentID string
	Gateway   string
}

// PaymentConfirmed is the event of a payment whose money arrived. The customer
// may have closed the page, so verify the payment and deliver the order in its
// listener too.
type PaymentConfirmed struct {
	// PaymentID is the ID that the application gave the payment.
	PaymentID string
	Gateway   string
	// ByHand tells that a person or the application confirmed it, and not the
	// SMS alone.
	ByHand bool
	// Deposit is what the bank's SMS told, or nil when it was confirmed without
	// one.
	Deposit *Deposit
	// By is who confirmed it, as [Confirm] was told, or "phone:" and the phone's
	// ID. It is empty when nobody did.
	By string
}

// DepositNeedsReview is the event of a deposit that didn't confirm a payment
// by itself. A person can do it in the app, or in the application with
// [Confirm].
type DepositNeedsReview struct {
	Deposit Deposit
	// PaymentID is the payment that waits for this amount, if there is one.
	PaymentID string
}

// DepositStatus is what became of a deposit.
type DepositStatus string

const (
	// DepositPaid means that it paid a payment.
	DepositPaid DepositStatus = "matched"
	// DepositUnmatched means that no payment waits for this amount.
	DepositUnmatched DepositStatus = "unmatched"
	// DepositReview means that a payment waits for it, but somebody must confirm
	// it.
	DepositReview DepositStatus = "review"
	// DepositHeld means that another shop of the phone has the same card, so the
	// app decides whose it is.
	DepositHeld DepositStatus = "held"
	// DepositDismissed means that a person said in the app that it isn't for a
	// payment, or that the money was for another shop.
	DepositDismissed DepositStatus = "dismissed"
	// DepositRejected means that the application said with [Reject] that it isn't
	// for the payment.
	DepositRejected DepositStatus = "rejected"
)

// known reports whether there is such a status.
func (s DepositStatus) known() bool {
	return slices.Contains([]DepositStatus{
		DepositPaid, DepositUnmatched, DepositReview, DepositHeld, DepositDismissed, DepositRejected,
	}, s)
}

// Deposit is all that the bank's SMS told of a deposit, and what became of it.
// What isn't known is nil, and null in its JSON, which has the times in Unix
// seconds.
type Deposit struct {
	ID     int64
	Status DepositStatus
	// Card is the ID of the shop's card that the money came to.
	Card string
	// Sender is who sent the SMS.
	Sender string
	// Amount is the exact amount that came.
	Amount pardakht.Money
	// ReceivedAt is the time of the SMS.
	ReceivedAt time.Time
	// PayerCard has the last four digits of the card that paid, if the SMS has
	// them.
	PayerCard *string
	// PayerName is who paid, if the SMS says it.
	PayerName *string
	// BalanceFollows tells whether the balance follows from the SMS before, or
	// is nil when nobody can tell. A false one may be forged.
	BalanceFollows *bool
	// PaymentID is the payment that has this amount, or that it paid.
	PaymentID *string
	// DecidedBy is who confirmed or rejected it.
	DecidedBy *string
	DecidedAt *time.Time
	Reason    *string
}

// MarshalJSON writes the deposit as the JSON API has it.
func (d Deposit) MarshalJSON() ([]byte, error) {
	var decided *int64
	if d.DecidedAt != nil {
		decided = new(d.DecidedAt.Unix())
	}

	return json.Marshal(struct {
		ID             int64          `json:"id"`
		Status         DepositStatus  `json:"status"`
		Card           string         `json:"card"`
		Sender         string         `json:"sender"`
		Amount         pardakht.Money `json:"amount"`
		ReceivedAt     int64          `json:"received_at"`
		PayerCard      *string        `json:"payer_card"`
		PayerName      *string        `json:"payer_name"`
		BalanceFollows *bool          `json:"balance_follows"`
		PaymentID      *string        `json:"payment"`
		DecidedBy      *string        `json:"decided_by"`
		DecidedAt      *int64         `json:"decided_at"`
		Reason         *string        `json:"reason"`
	}{
		d.ID, d.Status, d.Card, d.Sender, d.Amount, d.ReceivedAt.Unix(), d.PayerCard, d.PayerName,
		d.BalanceFollows, d.PaymentID, d.DecidedBy, decided, d.Reason,
	})
}

type storedDeposit struct {
	ID             int64
	DeviceID       int64
	SMSID          string `db:"sms_id"`
	Card           string
	Sender         string
	Amount         int64
	BalanceFollows *bool
	Status         DepositStatus
	PaymentRow     *int64 `db:"card_to_card_payment_id"`
	ReceivedAt     int64
	PayerCard      *string
	PayerName      *string
	DecidedBy      *string
	DecidedAt      *int64
	Reason         *string
}

// deposit returns the row as the application gets it.
func (d storedDeposit) deposit(paymentID *string) Deposit {
	var decided *time.Time
	if d.DecidedAt != nil {
		decided = new(time.Unix(*d.DecidedAt, 0))
	}

	return Deposit{
		ID: d.ID, Status: d.Status, Card: d.Card, Sender: d.Sender, Amount: pardakht.Rial(d.Amount), ReceivedAt: time.Unix(d.ReceivedAt, 0),
		PayerCard: d.PayerCard, PayerName: d.PayerName, BalanceFollows: d.BalanceFollows, PaymentID: paymentID,
		DecidedBy: d.DecidedBy, DecidedAt: decided, Reason: d.Reason,
	}
}

func deposits(ctx context.Context) *db.Query {
	return depositsTable(ctx).Select("id", "device_id", "sms_id", "card", "sender", "amount", "balance_follows", "status", "card_to_card_payment_id",
		"received_at", "payer_card", "payer_name", "decided_by", "decided_at", "reason")
}

// open are the statuses that wait for a decision. A held deposit can go to
// review, so in this order none is read twice.
var open = []DepositStatus{DepositReview, DepositHeld, DepositUnmatched}

func openDeposits(ctx context.Context) *db.Query {
	return deposits(ctx).WhereIn("status", open)
}

// Deposits returns the newest 100 deposits with this status, or with an empty
// one those that wait for a decision.
func Deposits(ctx context.Context, status DepositStatus) ([]Deposit, error) {
	// The index has the newest of one status, so each is asked for by itself, and
	// not all that are open are read.
	statuses := []DepositStatus{status}
	if status == "" {
		statuses = open
	}
	var rows []storedDeposit
	for _, one := range statuses {
		newest, err := deposits(ctx).Where("status", "=", one).OrderByDesc("received_at").OrderByDesc("id").Limit(100).Get[storedDeposit](ctx)
		if err != nil {
			return nil, err
		}
		rows = append(rows, newest...)
	}
	slices.SortFunc(rows, func(a, b storedDeposit) int {
		return cmp.Or(cmp.Compare(b.ReceivedAt, a.ReceivedAt), cmp.Compare(b.ID, a.ID))
	})
	rows = rows[:min(100, len(rows))]
	var ids []int64
	for _, row := range rows {
		if row.PaymentRow != nil {
			ids = append(ids, *row.PaymentRow)
		}
	}
	names := map[int64]*string{}
	if len(ids) > 0 {
		found, err := payments(ctx).WhereIn("id", ids).Get[payment](ctx)
		if err != nil {
			return nil, err
		}
		for _, row := range found {
			names[row.ID] = &row.PaymentID
		}
	}
	list := make([]Deposit, len(rows))
	for i, row := range rows {
		var paymentID *string
		if row.PaymentRow != nil {
			paymentID = names[*row.PaymentRow]
		}
		list[i] = row.deposit(paymentID)
	}

	return list, nil
}

// report is what a phone read in an SMS.
type report struct {
	SMSID          string  `json:"sms_id"`
	Card           string  `json:"card"`
	Sender         string  `json:"sender"`
	Amount         int64   `json:"amount"`
	BalanceFollows *bool   `json:"balance_follows"`
	ReceivedAt     int64   `json:"received_at"`
	PayerCard      *string `json:"payer_card"` // an older app doesn't send these two
	PayerName      *string `json:"payer_name"`
	// Hold only finds the payment, and leaves it to settle.
	Hold bool `json:"hold"`
}

// add records a deposit that a phone read, and confirms the payment that has
// its amount, or tells the application about it when that decides. It returns
// what became of it. The same SMS changes nothing the second time.
func (r report) add(ctx context.Context, cfg Config, phone int64) (DepositStatus, error) {
	var happened any
	status, err := db.TransactionValueWithAttempts(within(ctx), 3, func(ctx context.Context) (status DepositStatus, err error) {
		status, happened, err = r.store(ctx, cfg, phone)

		return status, err
	})
	if err == nil {
		tell(ctx, happened)
	}

	return status, err
}

// store is add inside a transaction. It returns also the event to tell after
// the commit.
func (r report) store(ctx context.Context, cfg Config, phone int64) (status DepositStatus, happened any, err error) {
	at := date.Now(ctx)
	added, err := depositsTable(ctx).InsertOrIgnore(ctx, db.Values{
		"device_id": phone, "sms_id": r.SMSID, "card": r.Card, "sender": r.Sender, "amount": r.Amount,
		"balance_follows": r.BalanceFollows, "status": DepositUnmatched, "received_at": r.ReceivedAt,
		"payer_card": r.PayerCard, "payer_name": r.PayerName, "created_at": at, "updated_at": at,
	})
	if err != nil {
		return "", nil, err
	}
	row, err := deposits(ctx).Where("sms_id", "=", r.SMSID).First[storedDeposit](ctx)
	if err != nil || added == 0 {
		return row.Status, nil, err
	}

	found, err := payments(ctx).Where("payable", "=", r.Amount).Where("status", "=", pending).
		Where("started_at", "<=", r.ReceivedAt+clock).Where("reserved_until", ">=", r.ReceivedAt).Get[payment](ctx)
	if err != nil {
		return "", nil, err
	}
	found = slices.DeleteFunc(found, func(row payment) bool { return !slices.Contains(row.cards(), r.Card) })
	if len(found) == 0 {
		return row.Status, DepositNeedsReview{Deposit: row.deposit(nil)}, nil
	}
	if len(found) > 1 {
		row.Status = DepositReview

		return row.Status, DepositNeedsReview{Deposit: row.deposit(nil)}, mark(ctx, row, nil)
	}

	match := found[0]
	reports := cfg.Confirm == ByApplication
	trusted := reports
	if !reports && (!cfg.CheckBalance || r.BalanceFollows == nil || *r.BalanceFollows) &&
		(cfg.ReviewAbove.Rial() == 0 || r.Amount < cfg.ReviewAbove.Rial()) {
		if trusted, err = Automatic(ctx); err != nil {
			return "", nil, err
		}
	}
	if trusted && !r.Hold && !reports {
		confirmed, err := pay(ctx, match, &row, false, "")
		if err != nil {
			return "", nil, err
		}
		if confirmed != nil {
			return DepositPaid, *confirmed, nil
		}
	}
	row.Status = DepositReview
	if trusted && r.Hold {
		row.Status = DepositHeld
	}
	switch deposit := row.deposit(&match.PaymentID); {
	case row.Status == DepositHeld:
	case reports:
		happened = DepositMatched{deposit, match.PaymentID, match.Gateway}
	default:
		happened = DepositNeedsReview{deposit, match.PaymentID}
	}

	return row.Status, happened, mark(ctx, row, &match.ID)
}

// prove notes that the balance of a deposit follows after all, because the
// message between them came late, and confirms the payment that waited for it.
func prove(ctx context.Context, cfg Config, smsID string) (happened any, err error) {
	one := openDeposits(ctx).Where("sms_id", "=", smsID)
	if _, err := one.Update(ctx, db.Values{"balance_follows": true}); err != nil {
		return nil, err
	}
	row, err := first[storedDeposit](ctx, one)
	if err != nil || row == nil || row.PaymentRow == nil || cfg.Confirm == ByApplication ||
		(cfg.ReviewAbove.Rial() != 0 && row.Amount >= cfg.ReviewAbove.Rial()) {
		return nil, err
	}
	automatic, err := Automatic(ctx)
	if err != nil || !automatic {
		return nil, err
	}
	found, err := first[payment](ctx, payments(ctx).Where("id", "=", *row.PaymentRow))
	if err != nil || found == nil {
		return nil, err
	}

	return paidEvent(pay(ctx, *found, row, false, ""))
}

// mark stores the status of an open deposit, and the payment that has its
// amount.
func mark(ctx context.Context, row storedDeposit, paymentRow *int64) error {
	_, err := depositsTable(ctx).Where("id", "=", row.ID).
		Update(ctx, db.Values{"status": row.Status, "card_to_card_payment_id": paymentRow, "updated_at": date.Now(ctx)})

	return err
}

// settle ends what a report with Hold left open: it pays the payment or tells
// the application about it, or says that the money was for another shop.
func settle(ctx context.Context, cfg Config, smsID string, ours bool) (bool, error) {
	if !ours {
		return closeDeposit(ctx, openDeposits(ctx).Where("sms_id", "=", smsID), DepositDismissed, Decision{})
	}

	return happens(ctx, func(ctx context.Context) (any, error) {
		row, err := first[storedDeposit](ctx, openDeposits(ctx).Where("sms_id", "=", smsID).LockForUpdate())
		if err != nil || row == nil || row.Status != DepositHeld || row.PaymentRow == nil {
			return nil, err
		}
		found, err := first[payment](ctx, payments(ctx).Where("id", "=", *row.PaymentRow))
		if err != nil || found == nil {
			return nil, err
		}
		if cfg.Confirm == ByApplication {
			row.Status = DepositReview

			return DepositMatched{row.deposit(&found.PaymentID), found.PaymentID, found.Gateway}, mark(ctx, *row, &found.ID)
		}
		automatic, err := Automatic(ctx)
		if err != nil || !automatic {
			return nil, err
		}

		return paidEvent(pay(ctx, *found, row, false, ""))
	})
}

// Decision is what the application says of a deposit.
type Decision struct {
	// PaymentID is the payment that the deposit paid, for a deposit without one
	// or of another one. Only [Confirm] uses it.
	PaymentID string
	// By is who decided, to keep with the deposit.
	By string
	// Reason is why it was rejected. Only [Reject] uses it.
	Reason string
}

// Confirm confirms the payment of a deposit, which [PaymentConfirmed] tells
// then. It returns false when the deposit or the payment was already decided, or
// there is no such one.
func Confirm(ctx context.Context, deposit int64, decision Decision) (bool, error) {
	return happens(ctx, func(ctx context.Context) (any, error) {
		row, err := first[storedDeposit](ctx, openDeposits(ctx).Where("id", "=", deposit).LockForUpdate())
		if err != nil || row == nil {
			return nil, err
		}
		var found *payment
		if decision.PaymentID != "" {
			found, err = pendingPayment(ctx, decision.PaymentID)
		} else if row.PaymentRow != nil {
			found, err = first[payment](ctx, payments(ctx).Where("id", "=", *row.PaymentRow))
		}
		if err != nil || found == nil {
			return nil, err
		}

		return paidEvent(pay(ctx, *found, row, true, decision.By))
	})
}

// ConfirmPayment confirms a payment whose deposit no SMS told of, such as a
// transfer to the Sheba. It returns false as [Confirm] does.
func ConfirmPayment(ctx context.Context, paymentID, by string) (bool, error) {
	return happens(ctx, func(ctx context.Context) (any, error) {
		found, err := pendingPayment(ctx, paymentID)
		if err != nil || found == nil {
			return nil, err
		}

		return paidEvent(pay(ctx, *found, nil, true, by))
	})
}

// Reject says that a deposit isn't for the payment. The payment stays open until
// its time is over, because its own deposit may still come. It returns false
// when the deposit was already decided, or there is no such one.
func Reject(ctx context.Context, deposit int64, decision Decision) (bool, error) {
	return closeDeposit(ctx, openDeposits(ctx).Where("id", "=", deposit), DepositRejected, decision)
}

func pendingPayment(ctx context.Context, paymentID string) (*payment, error) {
	return first[payment](ctx, payments(ctx).Where("payment_id", "=", paymentID).Where("status", "=", pending))
}

// confirmInApp confirms a payment as a person did in the app, with the deposit
// that paid it when there is one. It returns false when either was already used.
func confirmInApp(ctx context.Context, phone, paymentRow int64, depositRow *int64) (bool, error) {
	return happens(ctx, func(ctx context.Context) (any, error) {
		var row *storedDeposit
		if depositRow != nil {
			var err error
			if row, err = first[storedDeposit](ctx, openDeposits(ctx).Where("id", "=", *depositRow).LockForUpdate()); err != nil || row == nil {
				return nil, err
			}
		}
		found, err := first[payment](ctx, payments(ctx).Where("id", "=", paymentRow))
		if err != nil || found == nil {
			return nil, err
		}

		return paidEvent(pay(ctx, *found, row, true, byPhone(phone)))
	})
}

// happens runs change in one transaction, and tells the application its event. It
// returns false when change returns none.
func happens(ctx context.Context, change func(ctx context.Context) (any, error)) (bool, error) {
	happened, err := db.TransactionValueWithAttempts(within(ctx), 3, change)
	if err != nil {
		return false, err
	}
	tell(ctx, happened)

	return happened != nil, nil
}

// paidEvent makes no event of a payment that was already paid.
func paidEvent(confirmed *PaymentConfirmed, err error) (any, error) {
	if confirmed == nil {
		return nil, err
	}

	return *confirmed, err
}

// closeDeposit ends an open deposit without a payment.
func closeDeposit(ctx context.Context, deposit *db.Query, status DepositStatus, decision Decision) (bool, error) {
	at := date.Now(ctx)
	changed, err := deposit.Update(ctx, db.Values{
		"status": status, "decided_by": known(decision.By), "decided_at": at.Unix(), "reason": known(decision.Reason), "updated_at": at,
	})

	return changed == 1, err
}

// pay pays a payment once, whoever asks at the same time. It returns nil when it
// was already paid.
func pay(ctx context.Context, row payment, deposit *storedDeposit, byHand bool, by string) (*PaymentConfirmed, error) {
	at := date.Now(ctx)
	values := db.Values{"status": paid, "paid_at": at.Unix(), "decided_by": known(by), "updated_at": at}
	if deposit != nil {
		values["card"] = deposit.Card
	}
	changed, err := paymentsTable(ctx).Where("id", "=", row.ID).Where("status", "=", pending).Update(ctx, values)
	if err != nil || changed != 1 {
		return nil, err
	}
	confirmed := PaymentConfirmed{PaymentID: row.PaymentID, Gateway: row.Gateway, ByHand: byHand, By: by}
	if deposit != nil {
		deposit.Status, deposit.DecidedBy = DepositPaid, known(by)
		if byHand {
			deposit.DecidedAt = new(at.Unix())
		}
		if _, err := depositsTable(ctx).Where("id", "=", deposit.ID).Update(ctx, db.Values{
			"status": deposit.Status, "card_to_card_payment_id": row.ID, "decided_by": deposit.DecidedBy, "decided_at": deposit.DecidedAt, "updated_at": at,
		}); err != nil {
			return nil, err
		}
		confirmed.Deposit = new(deposit.deposit(&row.PaymentID))
		if byHand {
			if err := trust(ctx, *deposit); err != nil {
				return nil, err
			}
		}
	}

	return &confirmed, nil
}

// known returns nil for an empty text.
func known(text string) *string {
	if text == "" {
		return nil
	}

	return &text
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
	off, err := optionsTable(ctx).Where("name", "=", "automatic").Where("value", "=", "0").Exists(ctx)

	return !off, err
}

// SetAutomatic turns the automatic confirmation on or off.
func SetAutomatic(ctx context.Context, on bool) error {
	value := "0"
	if on {
		value = "1"
	}

	return optionsTable(ctx).UpdateOrInsert(ctx, db.Values{"name": "automatic"}, db.Values{"value": value})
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
// person, and the last payments. It has no deposits when the application decides
// about them, because then nobody can do it in the app.
func inbox(ctx context.Context, cfg Config) (map[string]any, error) {
	list := []inboxDeposit{}
	if cfg.Confirm == ByPhone {
		rows, err := openDeposits(ctx).Where("received_at", ">=", now(ctx)-3*day).OrderByDesc("received_at").Limit(50).Get[storedDeposit](ctx)
		if err != nil {
			return nil, err
		}
		for _, row := range rows {
			list = append(list, inboxDeposit{row.ID, row.Card, row.Amount, row.ReceivedAt, row.SMSID, row.Status != DepositUnmatched, row.PaymentRow})
		}
	}
	wait, err := waiting(ctx, day, 50)
	if err != nil {
		return nil, err
	}
	last, err := payments(ctx).Where("status", "=", paid).OrderByDesc("paid_at").Limit(20).Get[payment](ctx)
	if err != nil {
		return nil, err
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

	return map[string]any{"deposits": list, "waiting": show(wait), "paid": show(last)}, nil
}
