package cardtocard

import (
	"regexp"
	"slices"
	"strings"
	"unicode/utf8"
)

// Card is a card that customers pay to.
type Card struct {
	// ID never changes. [AddCard] gives it.
	ID     string `json:"id"`
	Number string `json:"number"`
	// Holder is whose card it is. Customers compare it with what their bank
	// shows.
	Holder string `json:"holder"`
	Bank   string `json:"bank"`
	// Account is the number of the card's account, for customers who would
	// rather transfer to it. The page shows it as it is written here.
	Account string `json:"account"`
	// Sheba is the account's Sheba (IBAN), with or without the IR.
	Sheba string `json:"sheba"`
}

// CardError tells what is wrong with a card.
type CardError struct {
	// Field is number, holder, bank, account, or sheba.
	Field string
	// Taken tells that the number is right, but another card has it.
	Taken bool
}

func (e *CardError) Error() string {
	switch {
	case e.Taken:
		return "another card has this number"
	case e.Field == "number":
		return "the card's number is wrong. Check each digit, because the customers pay to it"
	case e.Field == "holder":
		return "the card has no holder. The customers compare it with what their bank shows"
	case e.Field == "bank":
		return "the bank's name is too long"
	case e.Field == "account":
		return "the card's account number must have only digits, with dots or dashes between them"
	}

	return "the card's Sheba is wrong. Check each digit, because the customers pay to it"
}

var latinDigits = strings.NewReplacer("۰", "0", "۱", "1", "۲", "2", "۳", "3", "۴", "4", "۵", "5", "۶", "6", "۷", "7", "۸", "8", "۹", "9",
	"٠", "0", "١", "1", "٢", "2", "٣", "3", "٤", "4", "٥", "5", "٦", "6", "٧", "7", "٨", "8", "٩", "9")

// clean returns the card without what people write between the digits, which
// may be Persian ones.
func (c Card) clean() Card {
	c.Number = strings.Map(func(r rune) rune {
		if r < '0' || r > '9' {
			return -1
		}

		return r
	}, latinDigits.Replace(c.Number))
	c.Holder, c.Bank = strings.TrimSpace(c.Holder), strings.TrimSpace(c.Bank)
	c.Account = strings.TrimSpace(latinDigits.Replace(c.Account))
	c.Sheba = cleanSheba(latinDigits.Replace(c.Sheba))

	return c
}

// check returns the first thing that is wrong with a clean card, before a
// customer pays to it.
func (c Card) check() error {
	switch {
	case !validCard(c.Number):
		return &CardError{Field: "number"}
	case c.Holder == "" || utf8.RuneCountInString(c.Holder) > 100:
		return &CardError{Field: "holder"}
	case utf8.RuneCountInString(c.Bank) > 50:
		return &CardError{Field: "bank"}
	case c.Account != "" && (len(c.Account) > 40 || !account.MatchString(c.Account)):
		return &CardError{Field: "account"}
	case c.Sheba != "" && !validSheba(c.Sheba):
		return &CardError{Field: "sheba"}
	}

	return nil
}

// grouped returns a number in groups of four, to read.
func grouped(number string) string {
	var groups []string
	for part := range slices.Chunk([]byte(number), 4) {
		groups = append(groups, string(part))
	}

	return strings.Join(groups, " ")
}

// masked returns what the app needs to tell the cards apart.
func (c Card) masked() string { return c.Number[:4] + " **** **** " + c.Number[12:] }

var sixteen = regexp.MustCompile(`^[0-9]{16}$`)

var (
	account = regexp.MustCompile(`^[0-9]([-./ ]?[0-9])*$`)
	sheba   = regexp.MustCompile(`^IR[0-9]{24}$`)
)

// cleanSheba returns a Sheba with its IR and without what people write between
// the digits.
func cleanSheba(written string) string {
	number := strings.ToUpper(strings.NewReplacer(" ", "", "-", "").Replace(written))
	if number != "" && !strings.HasPrefix(number, "IR") {
		number = "IR" + number
	}

	return number
}

// validSheba reports whether a Sheba has 24 digits, of which the first two
// check the others as in every IBAN.
func validSheba(number string) bool {
	if !sheba.MatchString(number) {
		return false
	}
	rest := 0
	for _, digit := range number[4:] + "1827" + number[2:4] { // IR is 1827
		rest = (rest*10 + int(digit-'0')) % 97
	}

	return rest == 1
}

// validCard reports whether a number has 16 digits and the right last one,
// which is the Luhn check.
func validCard(number string) bool {
	if !sixteen.MatchString(number) {
		return false
	}
	sum := 0
	for i, digit := range number {
		value := int(digit - '0')
		if i%2 == 0 {
			value *= 2
		}
		if value > 9 {
			value -= 9
		}
		sum += value
	}

	return sum%10 == 0
}
