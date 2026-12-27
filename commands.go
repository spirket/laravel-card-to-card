package cardtocard

import (
	"cmp"
	"context"
	"errors"
	"flag"
	"strconv"
	"strings"

	laravel "go.laravel.com"
	"go.laravel.com/console"
	"go.laravel.com/date"
	"rsc.io/qr"
)

// pairCommand prints the code that connects a phone.
type pairCommand struct{ iphone string }

func (*pairCommand) Name() string { return "card-to-card:pair" }

func (*pairCommand) Description() string {
	return "Connect a phone that tells this site about deposits"
}

func (*pairCommand) Arguments() []laravel.Argument {
	return []laravel.Argument{{Name: "name", Description: "A name to know the phone by"}}
}

func (p *pairCommand) Flags(flags *flag.FlagSet) {
	flags.StringVar(&p.iphone, "iphone", "", "The `id` of a card, to connect an iPhone that gets its SMS")
}

func (p *pairCommand) Run(ctx context.Context, c *console.Console) error {
	name := strings.Join(c.Args, " ")
	if p.iphone != "" {
		key, err := PairIPhone(ctx, p.iphone, cmp.Or(name, "iPhone"))
		if err != nil {
			return err
		}
		c.Line("Write these in the Shortcut on the iPhone in the next 24 hours:")
		c.NewLine()
		c.Line("  URL: " + key.Address)
		c.Line("  key: " + key.Key)

		return nil
	}
	link, err := Pair(ctx, cmp.Or(name, "Phone"))
	if err != nil {
		return err
	}
	picture, err := qr.Encode(link.URL(), qr.M)
	if err != nil {
		return err
	}
	c.Line("Open the app in the next 10 minutes, and scan this or enter the two below:")
	c.NewLine()
	c.Line(terminal(picture))
	c.NewLine()
	c.Line("  Address: " + link.Address)
	c.Line("  Code:    " + link.Code)

	return nil
}

// terminal draws a QR code with two of its rows on each line. The light parts
// are drawn, because most terminals are dark.
func terminal(code *qr.Code) string {
	var text strings.Builder
	for y := -2; y < code.Size+2; y += 2 {
		for x := -2; x < code.Size+2; x++ {
			switch above, below := code.Black(x, y), code.Black(x, y+1); {
			case above && below:
				text.WriteRune(' ')
			case above:
				text.WriteRune('▄')
			case below:
				text.WriteRune('▀')
			default:
				text.WriteRune('█')
			}
		}
		text.WriteRune('\n')
	}

	return strings.TrimSuffix(text.String(), "\n")
}

// phonesCommand lists the connected phones, or cuts one off.
type phonesCommand struct{ revoke int64 }

func (*phonesCommand) Name() string { return "card-to-card:phones" }

func (*phonesCommand) Description() string {
	return "List the phones that tell this site about deposits"
}

func (p *phonesCommand) Flags(flags *flag.FlagSet) {
	flags.Int64Var(&p.revoke, "revoke", 0, "The `id` of a phone to cut off")
}

func (p *phonesCommand) Run(ctx context.Context, c *console.Console) error {
	if p.revoke != 0 {
		done, err := Revoke(ctx, p.revoke)
		if err != nil {
			return err
		}
		if !done {
			return errors.New("no connected phone has this id")
		}
		c.Success("The phone is cut off.")

		return nil
	}
	phones, err := Phones(ctx)
	if err != nil {
		return err
	}
	var rows [][]string
	for _, phone := range phones {
		rows = append(rows, []string{strconv.FormatInt(phone.ID, 10), phone.Name, strings.Join(phone.Cards, ", "), date.ForHumans(ctx, phone.LastSeenAt)})
	}
	c.Table([]string{"Id", "Name", "Cards", "Last seen"}, rows)

	return nil
}
