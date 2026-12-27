package cardtocard_test

import (
	"encoding/json"
	"errors"
	"fmt"
	"os"
	"testing"
	"time"

	"go.laravel.com/date"
	"go.laravel.com/db"
	"go.laravel.com/webtest"

	cardtocard "github.com/spirket/laravel-card-to-card"
	pardakht "github.com/spirket/laravel-pardakht"
)

// iphone is an iPhone whose Shortcut sends the SMS of the main card.
type iphone struct {
	*site
	cardtocard.IPhoneKey
}

func (s *site) iphone() iphone {
	s.t.Helper()
	key, err := cardtocard.PairIPhone(s.Context(), s.main, "Sara's iPhone")
	if err != nil {
		s.t.Fatal(err)
	}

	return iphone{s, key}
}

func (i iphone) send(text string) *webtest.Response {
	i.t.Helper()

	return i.PostJSON("/card-to-card/iphone", map[string]string{"key": i.Key, "text": text, "sender": "+98 21 000"})
}

type heardSMS struct {
	SMS    string  `json:"sms"`
	Status *string `json:"status"`
}

func (i iphone) says(text string) heardSMS {
	i.t.Helper()

	return i.send(text).AssertOK().JSON[heardSMS]()
}

func (i iphone) phone() cardtocard.Phone {
	i.t.Helper()
	phones, err := cardtocard.Phones(i.Context())
	if err != nil || len(phones) != 1 {
		i.t.Fatal(phones, err)
	}

	return phones[0]
}

func depositSMS(rials, balance int64) string {
	return fmt.Sprintf("واریز به حساب 1234567890\nمبلغ: %d ریال\nمانده: %d ریال", rials, balance)
}

// Rust and PHP read the same messages.
func TestReadsTheMessagesOfBanks(t *testing.T) {
	content, err := os.ReadFile("testdata/sms.json")
	if err != nil {
		t.Fatal(err)
	}
	var cases []struct {
		Name     string
		Account  string
		Patterns []string
		Messages []struct {
			Text, SMS string
			After     int64
			Confirm   *int // the place of the deposit that a person confirms after it
			Amount    int64
			Follows   *bool
			PayerCard *string `json:"payer_card"`
			PayerName *string `json:"payer_name"`
		}
	}
	if err := json.Unmarshal(content, &cases); err != nil {
		t.Fatal(err)
	}
	for _, test := range cases {
		t.Run(test.Name, func(t *testing.T) {
			s := newSite(t, func(c *cardtocard.Config) { c.SMSPatterns = test.Patterns })
			if _, err := cardtocard.ChangeCard(s.Context(), cardtocard.Card{ID: s.main, Holder: "سارا احمدی", Account: test.Account}); err != nil {
				t.Fatal(err)
			}
			iphone := s.iphone()
			ids := make([]int64, len(test.Messages))
			for i, message := range test.Messages {
				s.Travel(time.Duration(max(message.After, 1)) * time.Second)
				want(t, iphone.says(message.Text).SMS, message.SMS)
				if message.SMS != "repeated" {
					want(t, string(iphone.phone().LastSMS), message.SMS)
				}
				if message.SMS != "deposit" {
					continue
				}
				list, err := cardtocard.Deposits(s.Context(), "")
				if err != nil || len(list) == 0 {
					t.Fatal(list, err)
				}
				got := list[0]
				ids[i] = got.ID
				want(t, got.Amount.Rial(), message.Amount)
				want(t, got.ReceivedAt.Unix(), date.Now(s.Context()).Unix())
				want(t, jsonOf(got.BalanceFollows), jsonOf(message.Follows))
				want(t, jsonOf(got.PayerCard), jsonOf(message.PayerCard))
				want(t, jsonOf(got.PayerName), jsonOf(message.PayerName))
				if message.Confirm != nil {
					payment := s.start(250_000)
					if done, err := cardtocard.Confirm(s.Context(), ids[*message.Confirm], cardtocard.Decision{PaymentID: payment.ID}); err != nil || !done {
						t.Fatal(done, err)
					}
				}
			}
		})
	}
}

func TestAnIPhoneConfirmsAPayment(t *testing.T) {
	s := newSite(t, nil)
	iphone := s.iphone()
	connected := func() bool {
		done, err := cardtocard.Connected(s.Context(), iphone.Phone)
		if err != nil {
			t.Fatal(err)
		}

		return done
	}
	want(t, iphone.Address, "http://localhost/card-to-card/iphone")
	want(t, connected(), false)
	_, err := s.order(250_000, "early")
	s.wantCode(err, pardakht.GatewayUnreachable)

	want(t, iphone.says("").SMS, "test")
	want(t, connected(), true)
	payment := s.start(250_000)
	heard := iphone.says(depositSMS(payable(payment), 9_000_000))
	want(t, heard.SMS+" "+*heard.Status, "deposit matched")
	s.expect(payment, "")

	// The next one is forged: who wrote it doesn't know the balance.
	forged := s.start(250_000)
	want(t, *iphone.says(depositSMS(payable(forged), 9_999_999)).Status, "review")
	s.expect(forged, pardakht.InProgress)
	genuine := s.start(300_000)
	want(t, *iphone.says(depositSMS(payable(genuine), 9_000_000+payable(genuine))).Status, "matched")
	s.expect(genuine, "")
}

// The iPhone sends two messages of one moment at once, and the second one can
// be faster.
func TestMessagesInAnotherOrderConfirmTheirPayments(t *testing.T) {
	s := newSite(t, nil)
	iphone := s.iphone()
	iphone.says(depositSMS(1_000_000, 5_000_000))
	var payments []pardakht.Payment
	var texts []string
	balance := int64(5_000_000)
	for range 5 {
		payment := s.start(250_000)
		balance += payable(payment)
		payments, texts = append(payments, payment), append(texts, depositSMS(payable(payment), balance))
	}
	for _, i := range []int{3, 1, 4, 2} {
		want(t, *iphone.says(texts[i]).Status, "review")
	}
	s.expect(payments[3], pardakht.InProgress)
	want(t, *iphone.says(texts[0]).Status, "matched")
	for _, payment := range payments {
		s.expect(payment, "")
	}
	next := s.start(250_000)
	want(t, *iphone.says(depositSMS(payable(next), balance+payable(next))).Status, "matched")

	// Too late, only a person knows.
	late, early := s.start(300_000), s.start(300_000)
	balance += payable(next)
	want(t, *iphone.says(depositSMS(payable(early), balance+payable(late)+payable(early))).Status, "review")
	s.Travel(11 * time.Minute)
	want(t, *iphone.says(depositSMS(payable(late), balance+payable(late))).Status, "matched")
	s.expect(early, pardakht.InProgress)
}

// An iPhone is silent while no SMS comes, which says nothing about it.
func TestASilentIPhoneIsOnline(t *testing.T) {
	s := newSite(t, nil)
	iphone := s.iphone()
	iphone.says("")
	s.Travel(48 * time.Hour)
	payment := s.start(250_000)
	phone := iphone.phone()
	want(t, phone.Online && phone.IPhone, true)
	has(t, jsonOf(phone), `"iphone":true`, `"last_sms":"test"`)
	s.Travel(16 * time.Minute)
	s.expect(payment, pardakht.NotPaid) // it sends nothing later
}

func TestAnIPhoneNeedsItsKey(t *testing.T) {
	s := newSite(t, nil)
	iphone := s.iphone()
	hash, err := db.Table("card_to_card_devices").Value[string](s.Context(), "key_hash")
	if err != nil {
		t.Fatal(err)
	}
	want(t, len(hash), 64)
	for _, body := range []any{
		map[string]any{}, map[string]any{"key": nil, "text": "x"}, map[string]any{"key": hash}, map[string]any{"key": []int{1}},
	} {
		s.PostJSON("/card-to-card/iphone", body).AssertUnauthorized()
	}
	s.PostBody("/card-to-card/iphone", "application/json", []byte("{")).AssertStatus(400)
	// The Shortcut may send something else in place of a text.
	s.PostJSON("/card-to-card/iphone", map[string]any{"key": iphone.Key, "text": nil, "sender": map[string]int{"a": 1}}).AssertOK()

	if _, err := cardtocard.Revoke(s.Context(), iphone.Phone); err != nil {
		t.Fatal(err)
	}
	iphone.send(depositSMS(10_000, 20_000)).AssertUnauthorized()

	late := s.iphone()
	s.Travel(25 * time.Hour)
	late.send("").AssertUnauthorized()
}

func TestTheApplicationDecidesAboutTheDepositOfAnIPhone(t *testing.T) {
	s := newSite(t, func(c *cardtocard.Config) { c.Confirm = cardtocard.ByApplication })
	iphone := s.iphone()
	iphone.says("")
	payment := s.start(250_000)
	want(t, *iphone.says(depositSMS(payable(payment), 9_000_000)).Status, "review")
	s.expect(payment, pardakht.InProgress)
}

func TestTheManagerConnectsAnIPhone(t *testing.T) {
	s := newSite(t, nil)
	s.PostJSON("/admin/iphones", map[string]string{"card": s.main}).AssertForbidden()
	c := s.ActingAs(&manager{ID: 7})
	c.PostJSON("/admin/iphones", map[string]string{"card": "0"}).AssertUnprocessable().AssertJSONPath("field", "card")
	key := c.PostJSON("/admin/iphones", map[string]string{"card": s.main, "name": " Sara "}).AssertCreated().
		AssertHeader("Cache-Control", "no-store").JSON[struct {
		Phone int64  `json:"phone"`
		Key   string `json:"key"`
	}]()
	c.GetJSON(fmt.Sprintf("/admin/phones/%d", key.Phone)).AssertJSONPath("connected", false)
	c.GetJSON("/admin/phones").AssertDontSee("Sara")
	s.PostJSON("/card-to-card/iphone", map[string]string{"key": key.Key}).AssertOK()
	c.GetJSON(fmt.Sprintf("/admin/phones/%d", key.Phone)).AssertJSONPath("connected", true)
	c.GetJSON("/admin/phones").AssertJSONPath("phones.0.name", "Sara").AssertJSONPath("phones.0.iphone", true)

	if _, err := cardtocard.PairIPhone(s.Context(), "x", ""); !errors.Is(err, cardtocard.ErrNoCard) {
		t.Errorf("got %v", err)
	}
	s.Command("card-to-card:pair --iphone=" + s.main).AssertSuccessful().AssertOutputContains("/card-to-card/iphone")
}
