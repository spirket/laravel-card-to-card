package cardtocard

import (
	"cmp"
	"context"
	"crypto/rand"
	"encoding/json"
	mathrand "math/rand/v2"
	"slices"
	"strconv"
	"strings"

	"go.laravel.com/date"
	"go.laravel.com/db"

	pardakht "github.com/spirket/laravel-pardakht"
)

const (
	// clock is how much earlier than the payment a deposit's time may be, for
	// clocks that differ.
	clock = 60
	// claimLife is how long a payment that the customer says they paid waits
	// for a person.
	claimLife = day
	// lateLife is for how long an amount isn't used again, while there are
	// others.
	lateLife = 3 * day

	day = 86400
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

func payments(ctx context.Context) *db.Query {
	return paymentsTable(ctx).Select("id", "token", "payment_id", "gateway", "card", "cards", "amount", "payable",
		"callback_url", "status", "started_at", "expires_at", "reserved_until", "claimed_at", "paid_at")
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
	cfg, err := Settings(ctx)
	if err != nil {
		return false, err
	}
	cards, err := connectedCards(ctx, cfg)

	return len(cards) > 0, err
}

// reserve starts a payment with an amount that no other payment has had in the
// last minutes, whichever card the customer pays to. It is always more than
// the order's, never less.
func reserve(ctx context.Context, cfg Config, order pardakht.Order) (payment, error) {
	exists, err := payments(ctx).Where("gateway", "=", name).Where("payment_id", "=", order.ID).Exists(ctx)
	if err != nil {
		return payment{}, err
	}
	if exists {
		return payment{}, pardakht.Fail(pardakht.DuplicateOrder, "", "")
	}
	cards, err := connectedCards(ctx, cfg)
	if err != nil {
		return payment{}, err
	}
	if len(cards) == 0 {
		return payment{}, pardakht.Fail(pardakht.GatewayUnreachable, "", "no phone is connected")
	}
	at := date.Now(ctx)
	ids, err := json.Marshal(cards)
	if err != nil {
		return payment{}, err
	}
	payable, before, err := uniqueAmount(ctx, cfg, order.Amount.Rial(), at.Unix())
	if err != nil {
		return payment{}, err
	}
	row := payment{
		Token: rand.Text() + rand.Text(), Payable: payable, ExpiresAt: at.Unix() + seconds(cfg.PayFor),
	}
	// In a transaction of its own, because the application may have one, which
	// must survive a duplicate.
	err = db.Transaction(within(ctx), func(ctx context.Context) error {
		return paymentsTable(ctx).Insert(ctx, db.Values{
			"token": row.Token, "payment_id": order.ID, "gateway": name, "card": cards[0], "cards": string(ids),
			"amount": order.Amount.Rial(), "payable": payable, "callback_url": order.CallbackURL, "status": pending,
			"started_at": at.Unix(), "expires_at": row.ExpiresAt, "reserved_until": at.Unix() + seconds(cfg.ReserveFor),
			"created_at": at, "updated_at": at,
		})
	})
	if err != nil {
		// Nobody saw the amount, so it goes back to what it was. If this fails
		// too, it is only free some minutes later.
		_, _ = amountsTable(ctx).Where("payable", "=", payable).Update(ctx, db.Values{"reserved_until": before})
	}
	if db.IsUniqueViolation(err) { // the same order at the same time
		return payment{}, pardakht.Fail(pardakht.DuplicateOrder, "", "")
	}

	return row, err
}

// uniqueAmount takes an amount of 1 to MaxExtra tomans more than the order's. It
// returns also until when the amount was reserved before, to give it back.
func uniqueAmount(ctx context.Context, cfg Config, amount, at int64) (payable, before int64, err error) {
	most := amount + int64(cfg.MaxExtra)*10
	amounts := amountsTable(ctx)
	rows, err := amounts.Select("payable", "reserved_until").WhereBetween("payable", amount, most).
		Where("reserved_until", ">=", at-lateLife).Get[struct{ Payable, ReservedUntil int64 }](ctx)
	if err != nil {
		return 0, 0, err
	}
	late := make(map[int64]int64, len(rows))
	for _, row := range rows {
		late[row.Payable] = row.ReservedUntil
	}
	var free, again []int64
	for payable := amount + 10; payable <= most; payable += 10 {
		// People round to hundreds of tomans, so such an amount could be
		// another person's transfer.
		if payable%1000 == 0 && cfg.MaxExtra >= 100 {
			continue
		}
		if until, used := late[payable]; !used {
			free = append(free, payable)
		} else if until < at {
			again = append(again, payable)
		}
	}
	shuffle(free)
	take := func(payables []int64) (int64, error) {
		until := at + seconds(cfg.ReserveFor)
		for _, payable := range payables {
			took, err := amounts.InsertOrIgnore(ctx, db.Values{"payable": payable, "reserved_until": until})
			if err == nil && took == 0 {
				took, err = amounts.Where("payable", "=", payable).Where("reserved_until", "<", at).Update(ctx, db.Values{"reserved_until": until})
			}
			if err != nil || took == 1 {
				return payable, err
			}
		}

		return 0, nil
	}
	if payable, err = take(free); err != nil || payable != 0 {
		return payable, 0, err
	}

	// The amounts of the last days come after the others, because a transfer to
	// a Sheba can take hours, and it must not pay for somebody else's order. The
	// one that was used the longest ago comes first, and last are those whose
	// customers say that they paid.
	claimed, err := payments(ctx).WhereBetween("payable", amount, most).Where("status", "=", pending).
		Where("started_at", ">=", at-lateLife).Where("claimed_at", ">=", at-claimLife).Pluck[int64](ctx, "payable")
	if err != nil {
		return 0, 0, err
	}
	waits := make(map[int64]bool, len(claimed))
	for _, payable := range claimed {
		waits[payable] = true
	}
	slices.SortFunc(again, func(a, b int64) int { return cmp.Compare(late[a], late[b]) })
	quiet := slices.DeleteFunc(slices.Clone(again), func(payable int64) bool { return waits[payable] })
	again = slices.DeleteFunc(again, func(payable int64) bool { return !waits[payable] })
	// Payments that start together don't all ask for the same amount.
	shuffle(quiet[:len(quiet)/10])
	if payable, err = take(slices.Concat(quiet, again)); err != nil || payable != 0 {
		return payable, late[payable], err
	}

	return 0, 0, pardakht.Fail(pardakht.TooManyRequests, "", "every amount near this one is taken for some minutes")
}

func shuffle(amounts []int64) {
	mathrand.Shuffle(len(amounts), func(i, j int) { amounts[i], amounts[j] = amounts[j], amounts[i] })
}

// check returns the payment as paid, or why it isn't.
func check(ctx context.Context, asked pardakht.Payment) (pardakht.Payment, error) {
	row, err := first[payment](ctx, payments(ctx).Where("token", "=", asked.Token))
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
	waits, err := openDeposits(ctx).Where("card_to_card_payment_id", "=", row.ID).Exists(ctx)
	if err != nil || waits {
		return waits, err
	}
	// A phone that was offline may still bring the deposit. An iPhone doesn't
	// send again.
	phones, err := Phones(ctx)
	if err != nil {
		return false, err
	}
	for _, card := range row.cards() {
		heard := slices.ContainsFunc(phones, func(phone Phone) bool {
			return (phone.IPhone || phone.LastSeenAt.Unix() > row.ReservedUntil) && slices.Contains(phone.Cards, card)
		})
		if !heard {
			return at <= row.ReservedUntil+claimLife, nil
		}
	}

	return false, nil
}

// PaymentStatus is where a payment stands for its customer.
type PaymentStatus string

const (
	// PaymentPending means that the customer has time to pay.
	PaymentPending PaymentStatus = "pending"
	// PaymentReview means that a deposit with its amount came, and waits for a
	// decision.
	PaymentReview PaymentStatus = "review"
	PaymentPaid   PaymentStatus = "paid"
	// PaymentExpired means that the customer's time is over. A deposit that
	// comes late can still pay it.
	PaymentExpired PaymentStatus = "expired"
)

// CardPayment is a payment as its customer sees it. The JSON of [PaymentRoutes]
// is this. Its times are in Unix seconds.
type CardPayment struct {
	Token  string        `json:"token"`
	Status PaymentStatus `json:"status"`
	// Amount is the order's own.
	Amount pardakht.Money `json:"amount"`
	// Payable is the exact amount to pay, which is a little more.
	Payable pardakht.Money `json:"payable"`
	// Cards are those that the customer may pay to.
	Cards       []Card `json:"cards"`
	StartedAt   int64  `json:"started_at"`
	ExpiresAt   int64  `json:"expires_at"`
	SecondsLeft int64  `json:"seconds_left"`
	// Claimed tells that the customer says they paid.
	Claimed bool `json:"claimed"`
	// BackURL is the order's callback URL, with what Verify knows the payment
	// by.
	BackURL string `json:"back_url"`
	Shop    string `json:"shop"`
	Logo    string `json:"logo"`
}

// Payment returns a payment by its token, or nil when there is none.
func Payment(ctx context.Context, token string) (*CardPayment, error) {
	row, err := first[payment](ctx, payments(ctx).Where("token", "=", token))
	if err != nil || row == nil {
		return nil, err
	}
	cfg, err := Settings(ctx)
	if err != nil {
		return nil, err
	}
	cards, err := Cards(ctx)
	if err != nil {
		return nil, err
	}
	at := now(ctx)
	status := PaymentPending
	if row.Status == paid {
		status = PaymentPaid
	} else {
		waits, err := openDeposits(ctx).Where("card_to_card_payment_id", "=", row.ID).Exists(ctx)
		if err != nil {
			return nil, err
		}
		if waits {
			status = PaymentReview
		} else if at >= row.ExpiresAt {
			status = PaymentExpired
		}
	}

	return &CardPayment{
		Token: row.Token, Status: status, Amount: pardakht.Rial(row.Amount), Payable: pardakht.Rial(row.Payable),
		// A card that was removed after the payment started isn't shown.
		Cards:     slices.DeleteFunc(cards, func(card Card) bool { return !slices.Contains(row.cards(), card.ID) }),
		StartedAt: row.StartedAt, ExpiresAt: row.ExpiresAt, SecondsLeft: max(0, row.ExpiresAt-at),
		Claimed: row.ClaimedAt != nil, BackURL: back(*row), Shop: cfg.Shop, Logo: cfg.Logo,
	}, nil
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

// Claim notes that the customer says they paid, which brings the payment to
// the top of the lists.
func Claim(ctx context.Context, token string) error {
	at := date.Now(ctx)
	_, err := paymentsTable(ctx).Where("token", "=", token).Where("status", "=", pending).WhereNull("claimed_at").
		Update(ctx, db.Values{"claimed_at": at.Unix(), "updated_at": at})

	return err
}

// WaitingPayment is a payment that waits for its deposit. Its times are in Unix
// seconds.
type WaitingPayment struct {
	// PaymentID is the ID that the application gave the payment.
	PaymentID string         `json:"payment"`
	Gateway   string         `json:"gateway"`
	Amount    pardakht.Money `json:"amount"`
	Payable   pardakht.Money `json:"payable"`
	Cards     []string       `json:"cards"`
	StartedAt int64          `json:"started_at"`
	ExpiresAt int64          `json:"expires_at"`
	Claimed   bool           `json:"claimed"`
}

// Waiting returns the payments of the last three days that wait for their
// deposit, the newest 100, with those first whose customer says that they paid.
func Waiting(ctx context.Context) ([]WaitingPayment, error) {
	rows, err := waiting(ctx, 3*day, 100)
	list := make([]WaitingPayment, len(rows))
	for i, row := range rows {
		list[i] = WaitingPayment{
			row.PaymentID, row.Gateway, pardakht.Rial(row.Amount), pardakht.Rial(row.Payable),
			row.cards(), row.StartedAt, row.ExpiresAt, row.ClaimedAt != nil,
		}
	}

	return list, err
}

func waiting(ctx context.Context, life int64, most int) ([]payment, error) {
	return payments(ctx).Where("status", "=", pending).Where("started_at", ">=", now(ctx)-life).
		OrderByRaw("case when claimed_at is null then 1 else 0 end").OrderByDesc("started_at").Limit(most).Get[payment](ctx)
}

// connectedCards returns the cards that have a phone which spoke lately, in
// the order of [Cards].
func connectedCards(ctx context.Context, cfg Config) ([]string, error) {
	phones, err := phonesOf(ctx, cfg)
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
