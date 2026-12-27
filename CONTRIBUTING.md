# Working on the package

| Folder | Has |
| --- | --- |
| `php/` | The Laravel package. Its settings are in `php/config/card-to-card.php` |
| `app/` | The app for the phone. The screens are Flutter, and what reads SMS and talks to the site is Kotlin, in `app/android/app/src/main/kotlin` |
| `tools/docs/` | `build.js`, which makes the site from `README.md` and `README.fa.md`: each `##` heading is a page |
| `docs/` | The site on GitHub Pages. Only `style.css`, `site.js`, `fonts/`, and `images/` are written by hand |

## Checks

```shell
composer install && composer test && composer analyse && composer format -- --test
docker build --target test app
cd tools/docs && npm install && npm run build
```

Docker is all that the app needs. Its first build downloads Flutter and the Android SDK, about 6 GB. Set `CARD_TO_CARD_TEST_DATABASE_URL` to run the PHP tests on PostgreSQL or MySQL.

`docker build --target apk --output . app` makes an APK for trying a change on a phone. It is signed with a key made for that build, so uninstall the released app first.

## Releasing

1. Write the version in `CHANGELOG.md`, in the download links of both READMEs, and in `app/pubspec.yaml`, whose number after `+` must grow. Then build the site.
2. Publish a release on GitHub with a tag such as `v0.3.0`. The `release` workflow builds the APK, signs it, and adds it to the release.

Android updates an app only when its key is the same. The key is in the repository's secret `CARD_TO_CARD_ANDROID_KEY`, as its password, a colon, and the PKCS12 file in base64. The maintainer keeps a copy of it.
