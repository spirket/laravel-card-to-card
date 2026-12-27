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
}

// grouped returns the number in groups of four, to read.
func (c Card) grouped() string {
	var groups []string
	for part := range slices.Chunk([]byte(c.Number), 4) {
		groups = append(groups, string(part))
	}

	return strings.Join(groups, " ")
}

// masked returns what the app needs to tell the cards apart.
func (c Card) masked() string { return c.Number[:4] + " **** **** " + c.Number[12:] }

var sixteen = regexp.MustCompile(`^[0-9]{16}$`)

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
