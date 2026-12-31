package cardtocard

import (
	"strconv"
	"strings"
	"time"
	"unicode"
	"unicode/utf8"

	"github.com/dlclark/regexp2/v2"
)

// bankSMS is what a bank's message says. Amounts are in rials, and what the
// message doesn't say is nil or empty.
type bankSMS struct {
	deposit              bool
	amount, balance      *int64
	account              string
	payerCard, payerName *string
}

// maxSMS is far more than a bank writes, so that nobody can keep the patterns
// busy.
const maxSMS = 2000

// The messages of Iranian banks share these words and shapes, so no bank is
// known by name. The app for Android has the same patterns, and
// testdata/sms.json has what Go, Rust, and PHP must read alike.
const (
	number    = `(?<![\d/:.])\d{4,15}(?![\d/:])`
	afterName = `به|در|از|مبلغ|واریز|نشست|شد|شماره|کارت|حساب|بابت|با|تاریخ|ساعت|موجودی|مانده|انتقال`
)

var (
	otp         = pattern(`رمز|پویا|کد (?:تایید|تأیید|فعال|ورود)`)
	comesIn     = pattern(`واریز|نشست|بستانکار`)
	goesOut     = pattern(`برداشت|خرید|کسر|بدهکار|انتقال از`)
	mayComeIn   = pattern(`واریز|نشست|بستانکار|مانده|موجودی|به حساب`)
	balanceIs   = pattern(`(?:مانده|موجودی)[^\d\n+-]{0,20}\+?(-?\d+)-?`)
	accountIs   = pattern(`(?:حساب|سپرده|کارت)[\s:#*]{0,6}(?:شماره|شما)?[\s:]{0,4}([\d*xX.-]{4,30})`)
	signed      = pattern(`(?<![^\s:])([+-])\s?(?!98\d{10})(\d{4,15})(?![\d/:])|(?<![\d/:.*-])(\d{4,15})([+-])(?!\S)`)
	named       = pattern(`مبلغ[\s:]*(` + number + `)`)
	withUnit    = pattern(`(` + number + `)\s*(?:ریال|تومان)`)
	afterWord   = pattern(`(?:واریز|نشست|بستانکار)[^\d]{0,20}(` + number + `)`)
	anyNumber   = pattern(number)
	thousands   = pattern(`(?<=\d)[,٬،](?=\d{3}(?!\d))`)
	payerCardIs = pattern(`(?:از(?: شماره)? کارت|کارت (?:مبدا|مبدأ|فرستنده|(?:واریز|انتقال|پرداخت) ?(?:کننده|دهنده)))(?: شماره)?[\s:#]{0,4}([\d*xX.-]{4,30}(?: [\d*xX]{4}(?![\d*xX]))*)`)
	// The name ends at a number, a line, a mark, or a word that goes on with the
	// message.
	payerNameIs = pattern(`(?:از طرف|فرستنده|(?:واریز|انتقال|پرداخت) ?(?:کننده|دهنده))[ :]*((?!(?:` + afterName + `)(?![\p{L}\p{M}]))[\p{L}\p{M}]+(?: +[\p{L}\p{M}]+){0,7}?)(?= +(?:` + afterName + `)(?![\p{L}\p{M}])| *(?:[^\p{L}\p{M} ]|\z))`)
)

func pattern(source string) *regexp2.Regexp {
	compiled := regexp2.MustCompile(source)
	compiled.MatchTimeout = time.Second

	return compiled
}

// find returns the first match, or nil also when it takes too long.
func find(p *regexp2.Regexp, text string) *regexp2.Match {
	match, err := p.FindStringMatch(text)
	if err != nil {
		return nil
	}

	return match
}

func group(match *regexp2.Match, i int) string {
	if match == nil {
		return ""
	}

	return match.GroupByNumber(i).String()
}

// without returns the text with a space in place of a part of it.
func without(text string, part regexp2.Capture) string {
	runes := []rune(text)

	return string(runes[:part.RuneIndex]) + " " + string(runes[part.RuneIndex+part.RuneLength:])
}

// readSMS returns nil when the message isn't about money that moved in an
// account. A pattern of the site comes first.
func readSMS(text string, patterns []string) *bankSMS {
	if utf8.RuneCountInString(text) > maxSMS {
		return nil
	}
	text = cleanSMS(text)
	if find(otp, text) != nil {
		return nil
	}
	for _, own := range patterns {
		if sms := readOwn(text, own); sms != nil {
			return sms
		}
	}

	sms := parseSMS(text)
	if sms == nil || !sms.deposit {
		return sms
	}
	// The card of who paid isn't the shop's own, so the account is looked for
	// without it.
	if match := find(payerCardIs, text); match != nil {
		if rest := parseSMS(without(text, match.Capture)); rest != nil {
			sms = rest
		}
	}
	sms.payerCard, sms.payerName = lastFourOf(group(find(payerCardIs, text), 1)), nameIn(group(find(payerNameIs, text), 1))

	return sms
}

func parseSMS(text string) *bankSMS {
	inTomans := unitOf(text) == "t"
	sms := &bankSMS{}
	rest := text
	if match := find(balanceIs, text); match != nil {
		sms.balance = rials(group(match, 1), inTomans)
		rest = without(text, match.Capture)
	}
	if match := find(accountIs, rest); match != nil {
		sms.account = strings.Trim(group(match, 1), ".-")
		rest = without(rest, match.GroupByNumber(1).Capture)
	}

	sign := find(signed, rest)
	switch {
	case sign != nil:
		sms.deposit = group(sign, 1)+group(sign, 4) == "+"
	case find(comesIn, rest) != nil:
		sms.deposit = find(goesOut, rest) == nil
	case find(goesOut, rest) == nil:
		return nil
	}
	amount := group(sign, 2) + group(sign, 3)
	for _, place := range []*regexp2.Regexp{named, withUnit, afterWord} {
		if amount == "" {
			amount = group(find(place, rest), 1)
		}
	}
	sms.amount = rials(amount, inTomans)

	return sms
}

// readOwn reads a deposit with a pattern of the site. One that is wrong is
// passed over, so that it can't stop the others.
func readOwn(text, own string) *bankSMS {
	compiled, err := regexp2.Compile(own)
	if err != nil {
		return nil
	}
	compiled.MatchTimeout = time.Second
	match := find(compiled, text)
	if match == nil {
		return nil
	}
	of := func(name, otherwise string) string {
		if found := match.GroupByName(name); found != nil && len(found.Captures) > 0 {
			return found.String()
		}

		return otherwise
	}
	unit := of("unit", unitOf(text))
	inTomans := strings.HasPrefix(strings.ToLower(unit), "t") || strings.HasPrefix(unit, "ت")
	amount := rials(of("amount", ""), inTomans)
	if amount == nil {
		return nil
	}

	return &bankSMS{
		deposit: true, amount: amount,
		balance:   rials(of("balance", group(find(balanceIs, text), 1)), inTomans),
		account:   of("account", strings.Trim(group(find(accountIs, text), 1), ".-")),
		payerCard: lastFourOf(of("payerCard", group(find(payerCardIs, text), 1))),
		payerName: nameIn(of("payerName", group(find(payerNameIs, text), 1))),
	}
}

// mayBeDeposit reports whether a message that couldn't be read looks like it
// tells of a deposit, so that a person should know of it.
func mayBeDeposit(text string) bool {
	if utf8.RuneCountInString(text) > maxSMS {
		return false
	}
	text = cleanSMS(text)

	return find(mayComeIn, text) != nil &&
		find(otp, text) == nil && find(goesOut, text) == nil && find(anyNumber, text) != nil
}

// unitOf returns "t" for tomans. A message that has both units or none is in
// rials, as almost all of the banks write.
func unitOf(text string) string {
	if strings.Contains(text, "تومان") && !strings.Contains(text, "ریال") {
		return "t"
	}

	return ""
}

func rials(digits string, inTomans bool) *int64 {
	value, err := strconv.ParseInt(digits, 10, 64)
	if err != nil || value > 1e15 || value < -1e15 {
		return nil
	}
	if inTomans {
		value *= 10
	}

	return &value
}

// lastFourOf returns nil when the message hides them, or shows only the first
// digits.
func lastFourOf(card string) *string {
	card = strings.TrimRight(card, ".-")
	if len(card) < 4 || !lastFour.MatchString(card[len(card)-4:]) {
		return nil
	}

	return new(card[len(card)-4:])
}

func nameIn(text string) *string {
	return known(shortened(strings.Join(strings.Fields(text), " "), 100))
}

// cleanSMS returns the text with Latin digits without separators, Persian
// letters, and no invisible marks.
func cleanSMS(text string) string {
	text = strings.Map(func(r rune) rune {
		switch {
		case r >= '۰' && r <= '۹':
			return '0' + r - '۰'
		case r >= '٠' && r <= '٩':
			return '0' + r - '٠'
		case r == 'ي' || r == 'ى':
			return 'ی'
		case r == 'ك':
			return 'ک'
		case r == '\u200c' || r == '\u00a0' || r == '\t':
			return ' '
		case r == '\r' || unicode.Is(unicode.Bidi_Control, r):
			return -1
		case r == '−' || r == '–':
			return '-'
		}

		return r
	}, text)
	if cleaned, err := thousands.Replace(text, "", -1, -1); err == nil {
		return cleaned
	}

	return text
}

// names reports whether an account in a message, which may hide some digits, is
// the one that is written here.
func names(account, written string) bool {
	digits := strings.Map(func(r rune) rune {
		if r < '0' || r > '9' {
			return -1
		}

		return r
	}, written)
	parts := strings.FieldsFunc(account, func(r rune) bool { return r < '0' || r > '9' })
	if digits == "" || len(parts) == 0 {
		return false
	}
	first, last := parts[0], parts[len(parts)-1]
	switch fromStart, toEnd := strings.HasPrefix(account, first), strings.HasSuffix(account, last); {
	case account == first && len(first) > 4: // some banks leave out the zeros or the branch of an account
		return strings.Contains(digits, first)
	case toEnd && (!fromStart || len(parts) == 1):
		return strings.HasSuffix(digits, last)
	case fromStart && !toEnd:
		return strings.HasPrefix(digits, first)
	default:
		return fromStart && strings.HasPrefix(digits, first) && strings.HasSuffix(digits, last)
	}
}

// has reports whether an account in a message is this card's.
func (c Card) has(account string) bool {
	account = strings.NewReplacer(".", "", "-", "").Replace(account)
	// A longer part of a card's number is more likely another account.
	ofCard := len(account) == 4 || len(account) == 16 || strings.ContainsAny(account, "*xX")

	return ofCard && names(account, c.Number) || names(account, c.Account) || names(account, c.Sheba)
}
