package cardtocard

import (
	"regexp"
	"slices"
	"strings"
)

// Card is a card that customers pay to.
type Card struct {
	// ID is a short name that never changes, such as main.
	ID     string
	Number string
	// Holder is whose card it is. Customers compare it with what their bank
	// shows.
	Holder string
	Bank   string
	// Account is the number of the card's account, for customers who would
	// rather transfer to it. The page shows it as it is written here.
	Account string
	// Sheba is the account's Sheba (IBAN), with or without the IR.
	Sheba string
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
