package cardtocard

import (
	"context"
	"crypto/ecdsa"
	"crypto/elliptic"
	"crypto/rand"
	"crypto/sha256"
	"crypto/x509"
	"encoding/base64"
	"encoding/hex"
	"encoding/json"
	"encoding/pem"
	"errors"
	"fmt"
	"math/big"
	"net/http"
	"net/url"
	"strconv"
	"strings"
	"time"

	"go.laravel.com/date"
	"go.laravel.com/db"
	"go.laravel.com/urls"
	"rsc.io/qr"
)

const (
	// alphabet is without the letters and digits that look alike.
	alphabet = "23456789ABCDEFGHJKMNPQRSTUVWXYZ"
	codeLife = 10 * time.Minute
	// phoneClock is how far a phone's clock may be from the server's. The app
	// corrects its own after a refusal.
	phoneClock = 300
)

// Phone is a connected phone, which may tell this site about deposits. Its JSON
// has the time in Unix seconds.
type Phone struct {
	ID         int64
	Name       string
	Cards      []string // the IDs of the cards whose SMS come to it
	LastSeenAt time.Time
	// Online tells that it spoke within Config.PhoneTimeout. An iPhone is always
	// online, because it speaks only when an SMS comes.
	Online bool
	// IPhone tells that it was connected with [PairIPhone].
	IPhone bool
	// LastSMS is what the last message of an iPhone was, or empty for a phone
	// with the app.
	LastSMS SMSKind
}

type device struct {
	ID         int64
	Name       string
	PublicKey  *string // of a phone with the app
	KeyHash    *string // of an iPhone
	Heard      *string
	Cards      string
	LastSeenAt *int64
}

// devices are the phones that spoke at least once.
func devices(ctx context.Context) *db.Query {
	return devicesTable(ctx).Select("id", "name", "public_key", "key_hash", "heard", "cards", "last_seen_at").
		WhereNotNull("last_seen_at").WhereNull("revoked_at")
}

// Phones returns the connected phones.
func Phones(ctx context.Context) ([]Phone, error) {
	cfg, err := Settings(ctx)
	if err != nil {
		return nil, err
	}

	return phonesOf(ctx, cfg)
}

func phonesOf(ctx context.Context, cfg Config) ([]Phone, error) {
	rows, err := devices(ctx).OrderBy("id").Get[device](ctx)
	if err != nil {
		return nil, err
	}
	since := now(ctx) - seconds(cfg.PhoneTimeout)
	phones := make([]Phone, len(rows))
	for i, row := range rows {
		phones[i] = Phone{ID: row.ID, Name: row.Name}
		if err := json.Unmarshal([]byte(row.Cards), &phones[i].Cards); err != nil {
			return nil, err
		}
		if row.LastSeenAt != nil {
			phones[i].LastSeenAt, phones[i].Online = time.Unix(*row.LastSeenAt, 0), *row.LastSeenAt >= since
		}
		if row.KeyHash != nil {
			heard, err := row.heard()
			if err != nil {
				return nil, err
			}
			phones[i].IPhone, phones[i].Online, phones[i].LastSMS = true, true, heard.Last
		}
	}

	return phones, nil
}

// MarshalJSON writes the phone as the JSON API has it.
func (p Phone) MarshalJSON() ([]byte, error) {
	return json.Marshal(map[string]any{
		"id": p.ID, "name": p.Name, "cards": p.Cards, "last_seen_at": p.LastSeenAt.Unix(), "online": p.Online,
		"iphone": p.IPhone, "last_sms": known(string(p.LastSMS)),
	})
}

// PairingLink is what connects one phone to this site, once, in the next ten
// minutes. Whoever has it can confirm payments, so show it only to the shop's
// manager. Its JSON has everything that a page needs, with the QR code as the
// address of a picture.
type PairingLink struct {
	Phone     int64 // for [Connected]
	Address   string
	Code      string
	ExpiresAt time.Time
}

// Pair makes a link, a QR code, and a code that connect one phone. Only the
// code's hash is stored.
func Pair(ctx context.Context, phoneName string) (PairingLink, error) {
	address, err := phoneAddress(ctx, ".home")
	if err != nil {
		return PairingLink{}, err
	}
	code := make([]byte, 10)
	for i := range code {
		n, err := rand.Int(rand.Reader, big.NewInt(int64(len(alphabet))))
		if err != nil {
			return PairingLink{}, err
		}
		code[i] = alphabet[n.Int64()]
	}
	at := date.Now(ctx)
	expires := at.Add(codeLife)
	id, err := devicesTable(ctx).InsertGetID(ctx, db.Values{
		"name": phoneName, "code_hash": hash(string(code)), "code_expires_at": expires.Unix(), "cards": "[]", "created_at": at, "updated_at": at,
	})

	return PairingLink{Phone: id, Address: address, Code: string(code[:5]) + "-" + string(code[5:]), ExpiresAt: expires}, err
}

func phoneAddress(ctx context.Context, route string) (string, error) {
	if !urls.Has(ctx, name+route) {
		return "", errors.New("card-to-card: the phone has no address yet. Call PhoneRoutes in the routes of the application")
	}

	return urls.Route(ctx, name+route)
}

// URL opens the app on a phone that has it, and connects it after a question.
func (l PairingLink) URL() string {
	return "card-to-card://pair?site=" + url.QueryEscape(l.Address) + "&code=" + url.QueryEscape(l.Code)
}

// QR returns the link as a QR code, in SVG. Its colours are fixed, because
// cameras need a light background.
func (l PairingLink) QR() (string, error) {
	code, err := qr.Encode(l.URL(), qr.M)
	if err != nil {
		return "", err
	}
	var path strings.Builder
	for y := range code.Size {
		for x := range code.Size {
			if code.Black(x, y) {
				fmt.Fprintf(&path, "M%d %dh1v1h-1z", x, y)
			}
		}
	}
	box := code.Size + 8 // four empty squares on each side

	return fmt.Sprintf(`<svg xmlns="http://www.w3.org/2000/svg" viewBox="-4 -4 %[1]d %[1]d" shape-rendering="crispEdges" role="img" aria-label="QR">`+
		`<path fill="#fff" d="M-4-4h%[1]dv%[1]dh-%[1]dz"/><path fill="#0a0b0d" d="%[2]s"/></svg>`, box, path.String()), nil
}

// MarshalJSON writes the link with its URL and QR code.
func (l PairingLink) MarshalJSON() ([]byte, error) {
	picture, err := l.QR()
	if err != nil {
		return nil, err
	}

	return json.Marshal(map[string]any{
		"phone": l.Phone, "address": l.Address, "code": l.Code, "url": l.URL(), "expires_at": l.ExpiresAt.Unix(),
		"qr": "data:image/svg+xml;base64," + base64.StdEncoding.EncodeToString([]byte(picture)),
	})
}

// Connected reports whether the phone of a link or of an iPhone's key has used
// it.
func Connected(ctx context.Context, phone int64) (bool, error) {
	return devices(ctx).Where("id", "=", phone).Exists(ctx)
}

// Revoke cuts a phone off, for example a lost one. It returns false when no
// connected phone has the ID.
func Revoke(ctx context.Context, phone int64) (bool, error) {
	at := date.Now(ctx)
	changed, err := devicesTable(ctx).Where("id", "=", phone).WhereNull("revoked_at").
		Update(ctx, db.Values{"revoked_at": at.Unix(), "updated_at": at})

	return changed == 1, err
}

// connect gives the phone that has the code its place, and returns its ID, or
// zero when the code or the key is wrong. The phone keeps its private key, so
// what is stored here can't make a deposit.
func connect(ctx context.Context, code, publicKey string) (int64, error) {
	der, err := base64.StdEncoding.DecodeString(publicKey)
	if err != nil || p256(der) == nil {
		return 0, nil
	}
	code = strings.ToUpper(strings.NewReplacer("-", "", " ", "").Replace(code))
	at := date.Now(ctx)
	row, err := first[struct{ ID int64 }](ctx, devicesTable(ctx).Select("id").
		Where("code_hash", "=", hash(code)).Where("code_expires_at", ">=", at.Unix()).WhereNull("revoked_at"))
	if err != nil || row == nil {
		return 0, err
	}
	// The code goes away with its first use, whoever asks at the same time.
	changed, err := devicesTable(ctx).Where("id", "=", row.ID).WhereNotNull("code_hash").Update(ctx, db.Values{
		"code_hash": nil, "code_expires_at": nil, "last_seen_at": at.Unix(), "updated_at": at,
		"public_key": string(pem.EncodeToMemory(&pem.Block{Type: "PUBLIC KEY", Bytes: der})),
	})
	if err != nil || changed != 1 {
		return 0, err
	}

	return row.ID, nil
}

// authenticate returns the phone that signed a request, or why it was refused.
// The action, which is the last part of the address, is signed too.
func authenticate(ctx context.Context, header http.Header, action string, body []byte) (id int64, refused string, err error) {
	id, badID := strconv.ParseInt(header.Get("X-Card-To-Card-Device"), 10, 64)
	sent, badTime := strconv.ParseInt(header.Get("X-Card-To-Card-Time"), 10, 64)
	signature, badSignature := base64.StdEncoding.DecodeString(header.Get("X-Card-To-Card-Signature"))
	if badID != nil || badTime != nil || badSignature != nil {
		return 0, "unauthorized", nil
	}
	phone, err := first[device](ctx, devices(ctx).Where("id", "=", id))
	if err != nil || phone == nil || phone.PublicKey == nil {
		return 0, "unauthorized", err
	}
	block, _ := pem.Decode([]byte(*phone.PublicKey))
	if block == nil {
		return 0, "unauthorized", nil
	}
	signed := sha256.Sum256(fmt.Appendf(nil, "%s\n%s\n%s", action, header.Get("X-Card-To-Card-Time"), hash(string(body))))
	if key := p256(block.Bytes); key == nil || !ecdsa.VerifyASN1(key, signed[:], signature) {
		return 0, "unauthorized", nil
	}
	if apart := now(ctx) - sent; apart > phoneClock || apart < -phoneClock {
		return 0, "clock", nil
	}

	return id, "", nil
}

// seen notes that a phone spoke, and the cards whose SMS come to it.
func seen(ctx context.Context, phone int64, cards []string) error {
	ids, err := json.Marshal(cards)
	if err != nil {
		return err
	}
	at := date.Now(ctx)
	_, err = devicesTable(ctx).Where("id", "=", phone).
		Update(ctx, db.Values{"last_seen_at": at.Unix(), "cards": string(ids), "updated_at": at})

	return err
}

// p256 reads a public key, and returns nil when it isn't a P-256 one.
func p256(der []byte) *ecdsa.PublicKey {
	parsed, _ := x509.ParsePKIXPublicKey(der)
	key, ok := parsed.(*ecdsa.PublicKey)
	if !ok || key.Curve != elliptic.P256() {
		return nil
	}

	return key
}

// byPhone is what is kept of a decision in the app.
func byPhone(phone int64) string { return "phone:" + strconv.FormatInt(phone, 10) }

func hash(text string) string {
	sum := sha256.Sum256([]byte(text))

	return hex.EncodeToString(sum[:])
}
