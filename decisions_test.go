package cardtocard_test

import (
	"encoding/json"
	"strings"
	"testing"

	"go.laravel.com/eventtest"

	cardtocard "github.com/spirket/laravel-card-to-card"
	pardakht "github.com/spirket/laravel-pardakht"
)

// decides is a site where the phone reports and the application decides.
func decides(t *testing.T) *site {
	t.Helper()

	return newSite(t, func(cfg *cardtocard.Config) { cfg.Confirm = cardtocard.ByApplication })
}

func (s *site) deposits(status cardtocard.DepositStatus) []cardtocard.Deposit {
	s.t.Helper()
	list, err := cardtocard.Deposits(s.Context(), status)
	if err != nil {
		s.t.Fatal(err)
	}

	return list
}

func (s *site) confirm(deposit int64, decision cardtocard.Decision) bool {
	s.t.Helper()
	done, err := cardtocard.Confirm(s.Context(), deposit, decision)
	if err != nil {
		s.t.Fatal(err)
	}

	return done
}

func (s *site) reject(deposit int64, decision cardtocard.Decision) bool {
	s.t.Helper()
	done, err := cardtocard.Reject(s.Context(), deposit, decision)
	if err != nil {
		s.t.Fatal(err)
	}

	return done
}

func TestADepositPaysNothingUntilTheApplicationConfirmsIt(t *testing.T) {
	s := decides(t)
	events := eventtest.New(s, eventtest.Only(cardtocard.DepositMatched{}, cardtocard.PaymentConfirmed{}))
	p := s.phone()
	payment, err := s.order(250_000, "order-1")
	want(t, err, nil)

	want(t, p.deposit(payable(payment), map[string]any{"payer_card": "1234", "payer_name": "مریم رضایی"}), "review")
	id := s.deposits("")[0].ID
	events.AssertDispatched(func(e cardtocard.DepositMatched) bool {
		text, _ := json.Marshal(e.Deposit)
		want(t, string(text), `{"id":`+jsonOf(id)+`,"status":"review","card":"`+s.main+`","sender":"+989830009417","amount":`+payment.Meta["payable"]+
			`,"received_at":`+jsonOf(noon.Unix())+`,"payer_card":"1234","payer_name":"مریم رضایی","balance_follows":true,"payment":"order-1","decided_by":null,"decided_at":null,"reason":null}`)

		return e.PaymentID == "order-1" && e.Gateway == "card-to-card"
	})
	events.AssertNotDispatched[cardtocard.PaymentConfirmed]()
	s.expect(payment, pardakht.InProgress)

	want(t, s.confirm(id, cardtocard.Decision{By: "admin:7"}), true)
	want(t, s.confirm(id, cardtocard.Decision{By: "admin:8"}), false)
	want(t, s.reject(id, cardtocard.Decision{By: "admin:8"}), false)
	s.expect(payment, "")
	events.AssertDispatched(func(e cardtocard.PaymentConfirmed) bool {
		return e.PaymentID == "order-1" && e.ByHand && e.By == "admin:7" && *e.Deposit.DecidedBy == "admin:7" && e.Deposit.DecidedAt.Unix() == noon.Unix()
	})
	want(t, *s.deposits(cardtocard.DepositPaid)[0].DecidedBy, "admin:7")
	s.AssertDatabaseHas("card_to_card_payments", map[string]any{"token": payment.Token, "decided_by": "admin:7"})
}

func TestWhatTheSMSDoesNotHaveIsNull(t *testing.T) {
	s := decides(t)
	p := s.phone()
	want(t, p.deposit(payable(s.start(250_000)), map[string]any{"balance_follows": nil}), "review")
	text, _ := json.Marshal(s.deposits("")[0])
	has(t, string(text), `"payer_card":null,"payer_name":null,"balance_follows":null`)

	want(t, p.deposit(1230, map[string]any{"payer_card": nil, "payer_name": nil}), "unmatched")
	for _, wrong := range []map[string]any{{"payer_card": "12"}, {"payer_card": "6037991234567893"}, {"payer_name": strings.Repeat("م", 101)}} {
		body := map[string]any{"sms_id": smsID("a"), "card": s.main, "sender": "bank", "amount": 1000, "balance_follows": nil, "received_at": noon.Unix()}
		for key, value := range wrong {
			body[key] = value
		}
		p.ask("deposits", map[string]any{"deposits": []any{body}}).AssertUnprocessable()
	}
}

func TestTheApplicationDecidesAboutASuspiciousDepositToo(t *testing.T) {
	s := newSite(t, func(cfg *cardtocard.Config) {
		cfg.Confirm, cfg.ReviewAbove = cardtocard.ByApplication, pardakht.Toman(1000)
	})
	events := eventtest.New(s, eventtest.Only(cardtocard.DepositMatched{}))
	want(t, s.phone().deposit(payable(s.start(250_000)), map[string]any{"balance_follows": false}), "review")
	events.AssertDispatched(func(e cardtocard.DepositMatched) bool { return !*e.Deposit.BalanceFollows })
}

func TestARejectedDepositLeavesThePaymentOpenForItsOwn(t *testing.T) {
	s := decides(t)
	p := s.phone()
	payment := s.start(250_000)
	p.deposit(payable(payment), nil)
	id := s.deposits("")[0].ID
	want(t, s.reject(id, cardtocard.Decision{By: "admin:7", Reason: "از حساب دیگری است"}), true)
	want(t, s.confirm(id, cardtocard.Decision{}), false)
	want(t, len(s.deposits("")), 0)
	rejected := s.deposits(cardtocard.DepositRejected)[0]
	want(t, *rejected.DecidedBy+*rejected.Reason, "admin:7از حساب دیگری است")
	s.show(payment).AssertJSONPath("status", "pending")

	want(t, p.deposit(payable(payment), nil), "review")
	want(t, s.confirm(s.deposits("")[0].ID, cardtocard.Decision{}), true)
	s.expect(payment, "")
}

func TestTheApplicationChoosesThePaymentOfADeposit(t *testing.T) {
	s := decides(t)
	events := eventtest.New(s, eventtest.Only(cardtocard.PaymentConfirmed{}))
	p := s.phone()
	payment, _ := s.order(250_000, "order-1")
	p.deposit(2_500_000, nil)
	id := s.deposits("")[0].ID
	want(t, s.confirm(id, cardtocard.Decision{}), false)
	want(t, s.confirm(id, cardtocard.Decision{PaymentID: "nobody"}), false)
	waiting, err := cardtocard.Waiting(s.Context())
	want(t, err, nil)
	want(t, waiting[0].PaymentID, "order-1")
	want(t, s.confirm(id, cardtocard.Decision{PaymentID: "order-1"}), true)
	s.expect(payment, "")

	other, _ := s.order(250_000, "order-2")
	for _, first := range []bool{true, false} {
		done, err := cardtocard.ConfirmPayment(s.Context(), "order-2", "admin:7")
		want(t, done, first)
		want(t, err, nil)
	}
	s.expect(other, "")
	events.AssertDispatched(func(e cardtocard.PaymentConfirmed) bool { return e.PaymentID == "order-2" && e.Deposit == nil })
}

func TestThePhoneCanOnlyReport(t *testing.T) {
	s := decides(t)
	p := s.phone()
	payment := s.start(250_000)
	p.deposit(payable(payment), nil)
	id := s.deposits("")[0].ID
	p.ask("sync", map[string]any{"cards": []string{s.main}}).AssertJSONPath("confirm", "application").AssertJSONPath("automatic", false)
	list := p.inbox()
	want(t, len(list.Deposits), 0)
	for action, body := range map[string]map[string]any{
		"confirm": {"payment": list.Waiting[0].ID, "deposit": id}, "dismiss": {"deposit": id}, "automatic": {"on": true},
	} {
		p.ask(action, body).AssertForbidden().AssertJSONPath("error", "application")
	}
	want(t, s.status(payment), "pending")
	want(t, len(s.deposits("")), 1)
}

func TestAHeldDepositIsToldAfterTheAppKnowsWhoseItIs(t *testing.T) {
	s := decides(t)
	events := eventtest.New(s, eventtest.Only(cardtocard.DepositMatched{}))
	p := s.phone()
	ours, theirs := s.start(250_000), s.start(250_000)
	want(t, p.deposit(payable(ours), map[string]any{"sms_id": smsID("a"), "hold": true}), "held")
	want(t, p.deposit(payable(theirs), map[string]any{"sms_id": smsID("b"), "hold": true}), "held")
	events.AssertNotDispatched[cardtocard.DepositMatched]()

	want(t, p.done("settle", map[string]any{"sms_id": smsID("a"), "ours": true}), true)
	want(t, p.done("settle", map[string]any{"sms_id": smsID("a"), "ours": true}), false)
	want(t, p.done("settle", map[string]any{"sms_id": smsID("b"), "ours": false}), true)
	events.AssertDispatchedTimes[cardtocard.DepositMatched](1)
	want(t, s.status(ours), "pending")
	list := s.deposits("")
	want(t, len(list), 1)
	want(t, list[0].Status, cardtocard.DepositReview)
}

func TestTheManagerDecidesWithTheAPI(t *testing.T) {
	s := decides(t)
	p := s.phone()
	first, _ := s.order(250_000, "order-1")
	for _, id := range []string{"order-2", "order-3"} {
		_, err := s.order(250_000, id)
		want(t, err, nil)
	}
	p.deposit(payable(first), nil)
	p.deposit(2_500_000, nil)
	p.deposit(990, nil)
	for _, path := range []string{"deposits/1/confirm", "deposits/1/reject", "payments/order-1/confirm"} {
		s.PostJSON("/admin/"+path, nil).AssertForbidden()
	}
	s.GetJSON("/admin/deposits").AssertForbidden()
	s.GetJSON("/admin/payments").AssertForbidden()

	c := s.ActingAs(&manager{ID: 7})
	open := c.GetJSON("/admin/deposits").AssertOK().JSON[struct {
		Deposits []struct {
			ID      int64   `json:"id"`
			Payment *string `json:"payment"`
		} `json:"deposits"`
	}]().Deposits
	less, rounded, exact := open[0], open[1], open[2]
	want(t, *exact.Payment, "order-1")
	want(t, less.Payment == nil && rounded.Payment == nil, true)
	c.GetJSON("/admin/payments").AssertJSONPath("payments.2.claimed", false).AssertJSONMissingPath("payments.3")

	c.PostJSON("/admin/deposits/"+jsonOf(exact.ID)+"/confirm", nil).AssertNoContent()
	c.PostJSON("/admin/deposits/"+jsonOf(exact.ID)+"/confirm", nil).AssertConflict()
	c.PostJSON("/admin/deposits/"+jsonOf(rounded.ID)+"/confirm", map[string]string{"payment": "order-2"}).AssertNoContent()
	c.PostJSON("/admin/deposits/"+jsonOf(less.ID)+"/reject", map[string]string{"reason": "اشتباه"}).AssertNoContent()
	c.PostJSON("/admin/payments/order-3/confirm", nil).AssertNoContent()
	c.GetJSON("/admin/deposits").AssertExactJSON(map[string]any{"deposits": []any{}})
	c.GetJSON("/admin/deposits?status=rejected").AssertJSONPath("deposits.0.decided_by", "7").AssertJSONPath("deposits.0.reason", "اشتباه")
	c.GetJSON("/admin/deposits?status=other").AssertUnprocessable()
	c.GetJSON("/admin/payments").AssertExactJSON(map[string]any{"payments": []any{}})
}

func TestTheOpenDepositsOfAllStatusesAreInTheOrderOfTheirTime(t *testing.T) {
	s := newSite(t, nil)
	p := s.phone()
	payment := s.start(250_000)
	at := noon.Unix()
	p.deposit(1230, map[string]any{"received_at": at + 3})
	p.deposit(payable(payment), map[string]any{"received_at": at + 2, "balance_follows": false})
	p.deposit(4560, map[string]any{"received_at": at + 1})
	p.deposit(payable(payment), map[string]any{"received_at": at + 4, "hold": true})

	var got []cardtocard.DepositStatus
	for _, deposit := range s.deposits("") {
		got = append(got, deposit.Status)
	}
	want(t, jsonOf(got), `["held","unmatched","review","unmatched"]`)
}

func TestAnUnstorableCharacterDoesNotKeepBackTheOtherDeposits(t *testing.T) {
	s := newSite(t, nil)
	p := s.phone()
	want(t, p.deposit(1230, map[string]any{"sender": "Bank\x00", "payer_name": "Sara\x00"}), "unmatched")
	deposit := s.deposits("")[0]
	want(t, deposit.Sender, "Bank")
	want(t, *deposit.PayerName, "Sara")
}
