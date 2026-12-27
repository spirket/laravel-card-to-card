# Working on the package

| Folder | Has |
| --- | --- |
| `php/` | The Laravel package. Its settings are in `php/config/card-to-card.php` |
| `tools/docs/` | `build.js`, which makes the site from `README.md` and `README.fa.md`: each `##` heading is a page |
| `docs/` | The site on GitHub Pages. Only `style.css`, `site.js`, `fonts/`, and `images/` are written by hand |

The app for the phone is in a repository of its own, which isn't public. Please report what goes wrong in it [here](https://github.com/spirket/laravel-card-to-card/issues) too.

## Checks

```shell
composer install && composer test && composer analyse && composer format -- --test
cd tools/docs && npm install && npm run build
```

Set `CARD_TO_CARD_TEST_DATABASE_URL` to run the PHP tests on PostgreSQL or MySQL.

## Releasing

1. Write the version in `CHANGELOG.md`, and build the site.
2. Publish a release on GitHub with a tag such as `v0.3.0`. Packagist reads it by itself.

The app has its own releases. The [app release](https://github.com/spirket/laravel-card-to-card/releases/tag/app) always has the newest one, and the app's repository puts it there, so the address of the download never changes. Don't delete that release or its tag.
