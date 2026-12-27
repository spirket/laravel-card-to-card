# Working on the package

| Folder | Has |
| --- | --- |
| `*.go`, `database/` | The Go package, and the migrations that it copies into an application |
| `rust/` | The Rust crate |
| `resources/samples/` | The sample pages, for the three languages. The crate has a copy in `rust/resources/samples/`, and a test compares them |
| `php/` | The Laravel package. Its settings are in `php/config/card-to-card.php` |
| `tools/docs/` | `build.js`, which makes the site from `README.md` and `README.fa.md`: each `##` heading is a page |
| `docs/` | The site on GitHub Pages. Only `style.css`, `site.js`, `fonts/`, and `images/` are written by hand |

The app for the phone is in a repository of its own, which isn't public. Please report what goes wrong in it [here](https://github.com/spirket/laravel-card-to-card/issues) too.

## Checks

```shell
gofmt -l . && go vet ./... && go test -race ./...
cd rust && cargo fmt --check && cargo clippy --all-targets -- -D warnings && cargo test
composer install && composer test && composer analyse && composer format -- --test
cd tools/docs && npm install && npm run build
```

Set `CARD_TO_CARD_TEST_DATABASE_URL` to run the tests on PostgreSQL or MySQL. `.github/workflows/tests.yml` has an address of each. The Rust tests share that database, so run them with `cargo test -- --test-threads=1`.

The three languages do the same, so a change in one belongs in the others too.

The package loads no migration, route, or page by itself, reads nothing from the environment, and keeps no setting longer than one operation.

## Releasing

1. Write the version in `CHANGELOG.md` and `rust/Cargo.toml`, and build the site.
2. Publish a release on GitHub with a tag such as `v0.5.0`. Packagist and Go read it by themselves.
3. Publish the crate with `cargo publish` in `rust/`.

The app has its own releases. The [app release](https://github.com/spirket/laravel-card-to-card/releases/tag/app) always has the newest one, and the app's repository puts it there, so the address of the download never changes. Don't delete that release or its tag.
