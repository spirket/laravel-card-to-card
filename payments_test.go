package cardtocard_test

import (
	"context"
	"net/url"
	"strings"
	"testing"
	"time"

	laravel "go.laravel.com"
	"go.laravel.com/db"
	"go.laravel.com/eventtest"

	cardtocard "github.com/spirket/laravel-card-to-card"
	pardakht "github.com/spirket/laravel-pardakht"
)

func extra(tomans int) func(*cardtocard.Config) {
	return func(cfg *cardtocard.Config) { cfg.MaxExtra = tomans }
}

func TestTheAmountIsMoreThanTheOrderAndNeverTheSameFor15Minutes(t *testing.T) {
	s := newSite(t, extra(20))
	s.phone()
	seen := map[int64]bool{}
	for range 20 {
		rials := payable(s.start(250_000))
		if rials <= 2_500_000 || rials > 2_500_200 || rials%10 != 0 || seen[rials] {
			t.Errorf("got the amount %d", rials)
		}
		seen[rials] = true
	}

	s.Travel(15 * time.Minute)
	_, err := s.order(250_000, "late")
	s.wantCode(err, pardakht.TooManyRequests)

	s.Travel(time.Second)
	if !seen[payable(s.start(250_000))] {
		t.Error("an amount isn't free after its time")
	}
}

func TestOrdersOfNearAmountsDoNotShareAnAmount(t *testing.T) {
	s := newSite(t, extra(5))
	s.phone()
	seen := map[int64]bool{}
	for _, tomans := range []int64{1000, 1001, 1002, 1000, 1001} {
		seen[payable(s.start(tomans))] = true
	}
	want(t, len(seen), 5)
}

func TestAnAmountIsNotARoundNumber(t *testing.T) {
	s := newSite(t, extra(100))
	s.phone()
	for range 99 {
		if payable(s.start(250_000))%1000 == 0 {
			t.Error("got a round amount")
		}
	}
	_, err := s.order(250_000, "more")
	s.wantCode(err, pardakht.TooManyRequests)
}

func TestTheCustomerPaysToAnyOfTheCards(t *testing.T) {
	s := newSite(t, nil)
	p := s.phone(s.main, s.second)
	payment := s.start(250_000)

	s.show(payment).AssertOK().AssertJSONPath("cards.0.number", "6037991234567893").AssertJSONPath("cards.1.number", "6104331234567890")
	want(t, len(p.inbox().Waiting[0].Cards), 2)
	want(t, p.deposit(payable(payment), map[string]any{"card": s.second}), "matched")
	s.AssertDatabaseHas("card_to_card_payments", map[string]any{"token": payment.Token, "card": s.second})
}

func TestOnlyTheCardsOfAConnectedPhoneAreShown(t *testing.T) {
	s := newSite(t, nil)
	s.phone(s.second)
	s.show(s.start(250_000)).AssertOK().AssertJSONPath("cards.0.number", "6104331234567890").AssertJSONMissingPath("cards.1")
}

func TestAnAmountIsForOnePaymentOnAllTheCards(t *testing.T) {
	s := newSite(t, extra(1))
	s.phone(s.main, s.second)
	s.start(250_000)
	_, err := s.order(250_000, "other")
	s.wantCode(err, pardakht.TooManyRequests)
}

func TestAPaymentIsNotUnpaidUntilThePhonesOfAllItsCardsWereHeard(t *testing.T) {
	s := newSite(t, nil)
	first, second := s.phone(s.main), s.phone(s.second)
	payment := s.start(250_000)
	s.Travel(20 * time.Minute)

	first.ask("sync", map[string]any{"cards": []string{s.main}})
	s.expect(payment, pardakht.InProgress)
	second.ask("sync", map[string]any{"cards": []string{s.second}})
	s.expect(payment, pardakht.NotPaid)
}

func TestADepositConfirmsThePayment(t *testing.T) {
	s := newSite(t, nil)
	events := eventtest.New(s, eventtest.Only(cardtocard.PaymentConfirmed{}))
	p := s.phone()
	payment, err := s.order(250_000, "order-1")
	if err != nil {
		t.Fatal(err)
	}
	other := s.start(250_000)
	s.expect(payment, pardakht.InProgress)

	s.Travel(3 * time.Minute)
	want(t, p.deposit(payable(payment), nil), "matched")
	verified := s.expectBack(payment, url.Values{"card-to-card": {payment.Token}}, "")
	want(t, verified.Status, pardakht.StatusPaid)
	want(t, verified.Amount, pardakht.Toman(250_000))
	want(t, verified.TrackingCode != "", true)
	s.expect(other, pardakht.InProgress)
	events.AssertDispatched(func(e cardtocard.PaymentConfirmed) bool {
		return e.PaymentID == "order-1" && !e.ByHand && e.By == "" && e.Deposit.Status == cardtocard.DepositPaid && *e.Deposit.PaymentID == "order-1"
	})
}

func TestTheSameSMSCountsOnce(t *testing.T) {
	s := newSite(t, nil)
	p := s.phone()
	payment := s.start(250_000)
	sms := map[string]any{"sms_id": smsID("one")}
	want(t, p.deposit(payable(payment), sms), "matched")
	want(t, p.deposit(payable(payment), sms), "matched")
	s.AssertDatabaseCount("card_to_card_deposits", 1)

	// Another transfer of the same amount is not for the payment that is
	// already paid.
	want(t, p.deposit(payable(payment), nil), "unmatched")
}

func TestAFailingListenerDoesNotLoseThePayment(t *testing.T) {
	s := newSite(t, nil, laravel.Listen(failing))
	p := s.phone()
	payment := s.start(250_000)
	want(t, p.deposit(payable(payment), nil), "matched")
	s.expect(payment, "")
	s.AssertReported(errMail)
}

func TestARoundedAmountWaitsForAPerson(t *testing.T) {
	s := newSite(t, nil)
	events := eventtest.New(s, eventtest.Only(cardtocard.PaymentConfirmed{}, cardtocard.DepositNeedsReview{}))
	p := s.phone()
	payment := s.start(250_000)
	want(t, p.deposit(2_500_000, nil), "unmatched")
	events.AssertDispatched(func(e cardtocard.DepositNeedsReview) bool {
		return e.Deposit.Amount == pardakht.Rial(2_500_000) && e.PaymentID == ""
	})

	list := p.inbox()
	ids := map[string]any{"payment": list.Waiting[0].ID, "deposit": list.Deposits[0].ID}
	want(t, p.done("confirm", ids), true)
	want(t, p.done("confirm", ids), false)
	s.expect(payment, "")
	events.AssertDispatched(func(e cardtocard.PaymentConfirmed) bool { return e.ByHand && strings.HasPrefix(e.By, "phone:") })
	list = p.inbox()
	want(t, [3]int{len(list.Deposits), len(list.Waiting), len(list.Paid)}, [3]int{0, 0, 1})
}

func TestOneDepositCannotConfirmTwoPayments(t *testing.T) {
	s := newSite(t, nil)
	p := s.phone()
	s.start(250_000)
	s.start(250_000)
	p.deposit(2_500_000, nil)
	list := p.inbox()
	want(t, p.done("confirm", map[string]any{"payment": list.Waiting[0].ID, "deposit": list.Deposits[0].ID}), true)
	want(t, p.done("confirm", map[string]any{"payment": list.Waiting[1].ID, "deposit": list.Deposits[0].ID}), false)
	want(t, len(p.inbox().Waiting), 1)
}

func TestADismissedDepositLeavesTheList(t *testing.T) {
	p := newSite(t, nil).phone()
	p.deposit(999_990, nil)
	id := map[string]any{"deposit": p.inbox().Deposits[0].ID}
	want(t, p.done("dismiss", id), true)
	want(t, p.done("dismiss", id), false)
	want(t, len(p.inbox().Deposits), 0)
}

func TestABalanceThatDoesNotFollowWaitsForAPerson(t *testing.T) {
	s := newSite(t, nil)
	p := s.phone()
	payment := s.start(250_000)
	want(t, p.deposit(payable(payment), map[string]any{"balance_follows": false}), "review")
	s.Travel(2 * time.Hour)
	p.ask("sync", map[string]any{"cards": []string{s.main}})
	// The money may be there, so the payment has not failed.
	s.expect(payment, pardakht.InProgress)
	list := p.inbox()
	want(t, list.Deposits[0].Review, true)
	want(t, *list.Deposits[0].Payment, list.Waiting[0].ID)
}

func TestAnUnknownBalanceIsFine(t *testing.T) {
	s := newSite(t, nil)
	want(t, s.phone().deposit(payable(s.start(250_000)), map[string]any{"balance_follows": nil}), "matched")
}

func TestTheBalanceCheckCanBeOff(t *testing.T) {
	s := newSite(t, func(cfg *cardtocard.Config) { cfg.CheckBalance = false })
	want(t, s.phone().deposit(payable(s.start(250_000)), map[string]any{"balance_follows": false}), "matched")
}

func TestALargePaymentWaitsForAPerson(t *testing.T) {
	s := newSite(t, func(cfg *cardtocard.Config) { cfg.ReviewAbove = pardakht.Toman(200_000) })
	p := s.phone()
	want(t, p.deposit(payable(s.start(200_000)), nil), "review")
	want(t, p.deposit(payable(s.start(100_000)), nil), "matched")
}

func TestTheTimeOfTheSMSDecidesAndNotTheTimeItReachedTheSite(t *testing.T) {
	s := newSite(t, nil)
	p := s.phone()
	late, tooLate := s.start(250_000), s.start(250_000)
	s.Travel(3 * time.Hour)
	want(t, p.deposit(payable(late), map[string]any{"received_at": noon.Unix() + 14*60}), "matched")
	want(t, p.deposit(payable(tooLate), map[string]any{"received_at": noon.Unix() + 16*60}), "unmatched")
	s.expect(late, "")
}

func TestADepositBeforeThePaymentOrToAnotherCardDoesNotCount(t *testing.T) {
	s := newSite(t, nil)
	p := s.phone()
	payment := s.start(250_000)
	p.ask("sync", map[string]any{"cards": []string{s.main, s.second}}) // the page didn't show the second card
	want(t, p.deposit(payable(payment), map[string]any{"received_at": noon.Unix() - 120}), "unmatched")
	want(t, p.deposit(payable(payment), map[string]any{"card": s.second}), "unmatched")
	want(t, p.deposit(payable(payment)-10, nil), "unmatched")
}

func TestAnUnpaidPaymentFailsOnlyAfterThePhoneSpokeAgain(t *testing.T) {
	s := newSite(t, nil)
	p := s.phone()
	payment := s.start(250_000)
	s.Travel(16 * time.Minute)
	s.expect(payment, pardakht.InProgress)
	p.ask("sync", map[string]any{"cards": []string{s.main}})
	payment = s.expect(payment, pardakht.NotPaid)
	want(t, payment.Status, pardakht.StatusFailed)

	// A person can still confirm it.
	want(t, p.done("confirm", map[string]any{"payment": p.inbox().Waiting[0].ID}), true)
	s.expect(payment, "")
}

func TestAPaymentDoesNotStartWithoutAConnectedPhone(t *testing.T) {
	s := newSite(t, nil)
	_, err := s.order(1000, "a")
	s.wantCode(err, pardakht.GatewayUnreachable)
	want(t, len(pardakht.Available(s.Context(), pardakht.Toman(1000))), 0)

	s.phone()
	want(t, pardakht.Available(s.Context(), pardakht.Toman(1000))[0].Name, "card-to-card")
	want(t, len(pardakht.Available(s.Context(), pardakht.Rial(10_005))), 0)

	s.Travel(61 * time.Minute)
	_, err = s.order(1000, "b")
	s.wantCode(err, pardakht.GatewayUnreachable)
}

func TestAPaymentIsNotVerifiedAsAnother(t *testing.T) {
	s := newSite(t, nil)
	p := s.phone()
	first := s.start(250_000)
	p.deposit(payable(first), nil)
	unpaid := s.start(900_000)
	s.expectBack(unpaid, url.Values{"card-to-card": {first.Token}}, pardakht.CallbackMismatch)
	unpaid.Token = first.Token
	s.expect(unpaid, pardakht.PaymentNotFound)
	first.Amount = pardakht.Toman(900_000)
	s.expect(first, pardakht.AmountMismatch)
}

func TestAnIDIsUsedOnce(t *testing.T) {
	s := newSite(t, nil)
	s.phone()
	if _, err := s.order(1000, "a"); err != nil {
		t.Fatal(err)
	}
	_, err := s.order(1000, "a")
	s.wantCode(err, pardakht.DuplicateOrder)
}

func TestTheAmountOfTheLongestAgoIsUsedAgainFirst(t *testing.T) {
	s := newSite(t, extra(4))
	p := s.phone()
	used := make([]pardakht.Payment, 3)
	for i := range used {
		used[i] = s.start(250_000)
		s.Travel(time.Minute)
	}
	want(t, cardtocard.Claim(s.Context(), used[0].Token), nil)
	s.Travel(20 * time.Minute)
	p.ask("sync", map[string]any{"cards": []string{s.main}})

	// First the one that nobody had, then the one of the longest ago, and last
	// the one whose customer says that they paid.
	fresh := payable(s.start(250_000))
	for _, payment := range used {
		want(t, payable(payment) != fresh, true)
	}
	for _, payment := range []pardakht.Payment{used[1], used[2], used[0]} {
		want(t, payable(s.start(250_000)), payable(payment))
	}
	_, err := s.order(250_000, "more")
	s.wantCode(err, pardakht.TooManyRequests)
}

func TestTheSameOrderAtTheSameTimeKeepsNoAmount(t *testing.T) {
	first := true
	s := listeningSite(t, cardtocard.New(extra(1)), func(ctx context.Context, query db.ExecutedQuery) {
		if !first || !strings.HasPrefix(query.SQL, "insert") || !strings.Contains(query.SQL, "card_to_card_amounts") {
			return
		}
		first = false // the other request is faster
		if err := db.Table("card_to_card_payments").Insert(ctx, db.Values{
			"token": "other", "payment_id": "a", "gateway": "card-to-card", "card": "1", "cards": "[]", "amount": 10, "payable": 10,
			"callback_url": "", "status": "pending", "started_at": 1, "expires_at": 1, "reserved_until": 1,
		}); err != nil {
			t.Error(err)
		}
	})
	s.phone()
	_, err := s.order(250_000, "a")
	s.wantCode(err, pardakht.DuplicateOrder)
	want(t, first, false)
	s.start(250_000) // the only amount is free
}
