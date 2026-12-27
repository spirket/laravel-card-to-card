package cardtocard

import (
	"context"
	"embed"
	"flag"
	"fmt"
	"io/fs"
	"os"
	"path/filepath"
	"strconv"
	"strings"

	laravel "go.laravel.com"
	"go.laravel.com/config"
	"go.laravel.com/console"

	"github.com/spirket/laravel-card-to-card/database/migrations"
)

// samples are pages that an application can start from. They only ask the JSON
// API, and the package itself uses none of them.
//
//go:embed resources/samples
var samples embed.FS

// publishCommand copies the migrations or the sample pages into the
// application.
type publishCommand struct{ force bool }

func (*publishCommand) Name() string { return "card-to-card:publish" }

func (*publishCommand) Description() string {
	return "Copy the migrations or the sample pages into the application"
}

func (*publishCommand) Arguments() []laravel.Argument {
	return []laravel.Argument{{Name: "WHAT", Description: "migrations or views", Required: true}}
}

func (p *publishCommand) Flags(flags *flag.FlagSet) {
	flags.BoolVar(&p.force, "force", false, "Write over the files that are there")
}

func (p *publishCommand) Run(ctx context.Context, c *console.Console) error {
	app := config.From(ctx).App
	switch c.Args[0] {
	case "views":
		// Not in vendor, where Laravel takes only the views that a package has.
		views := filepath.Join(app.BasePath, "resources", "views", name)
		if err := p.copy(c, samples, "resources/samples/views", views, nil); err != nil {
			return err
		}

		return p.copy(c, samples, "resources/samples/public", app.PublicPath("vendor", name), nil)
	case "migrations":
		settings := from(ctx).config
		if err := p.copy(c, migrations.Sources, ".", filepath.Join(app.BasePath, "database", "migrations"), settings.named); err != nil {
			return err
		}
		c.Line("Add those that All in database/migrations/migrations.go doesn't have:")
		c.NewLine()
		for _, migration := range migrations.All {
			function, err := functionOf(migration.Name)
			if err != nil {
				return err
			}
			c.Linef("\t{Name: %q, Run: %s},", migration.Name, function)
		}

		return nil
	}

	return console.Usagef("choose `migrations` or `views`, not `%s`", c.Args[0])
}

// copy writes the files below from into to, and leaves those that are there.
func (p *publishCommand) copy(c *console.Console, files fs.FS, from, to string, change func(string) string) error {
	return fs.WalkDir(files, from, func(file string, entry fs.DirEntry, err error) error {
		if err != nil || entry.IsDir() {
			return err
		}
		content, err := fs.ReadFile(files, file)
		if err != nil {
			return err
		}
		if change != nil {
			content = []byte(change(string(content)))
		}
		target := filepath.Join(to, filepath.FromSlash(strings.TrimPrefix(file, from+"/")))
		if _, err := os.Stat(target); err == nil && !p.force {
			c.Warnf("`%s` already exists.", target)

			return nil
		}
		if err := os.MkdirAll(filepath.Dir(target), 0o755); err != nil {
			return err
		}
		if err := os.WriteFile(target, content, 0o644); err != nil {
			return err
		}
		c.Successf("Copied to `%s`.", target)

		return nil
	})
}

// named returns the source of a migration with the names and the connection of
// the settings.
func (c Config) named(source string) string {
	usual := defaults("").Tables
	source = strings.NewReplacer(
		strconv.Quote(usual.Payments), strconv.Quote(c.Tables.Payments), strconv.Quote(usual.Deposits), strconv.Quote(c.Tables.Deposits),
		strconv.Quote(usual.Cards), strconv.Quote(c.Tables.Cards), strconv.Quote(usual.Devices), strconv.Quote(c.Tables.Devices),
		strconv.Quote(usual.Amounts), strconv.Quote(c.Tables.Amounts), strconv.Quote(usual.Options), strconv.Quote(c.Tables.Options),
	).Replace(source)
	if c.Connection == "" {
		return source
	}

	return strings.NewReplacer(
		"\t\"go.laravel.com/schema\"", "\t\"go.laravel.com/db\"\n\t\"go.laravel.com/schema\"",
		"(ctx context.Context) error {\n", "(ctx context.Context) error {\n\tctx = db.Connection(ctx, "+strconv.Quote(c.Connection)+")\n",
	).Replace(source)
}

// functionOf returns the name of the function in the file of a migration.
func functionOf(migration string) (string, error) {
	source, err := migrations.Sources.ReadFile(migration + ".go")
	if err != nil {
		return "", err
	}
	_, after, found := strings.Cut(string(source), "\nfunc ")
	function, _, _ := strings.Cut(after, "(")
	if !found {
		return "", fmt.Errorf("the migration %s has no function", migration)
	}

	return function, nil
}
