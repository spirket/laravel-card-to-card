# Changelog

## 0.2.1

- Each release has the app ready to install, signed with one key so that a new version installs over the old one. Uninstall a test version first.
- The page that connects phones links to the download of the app. Change it with `CARD_TO_CARD_APP_URL`.
- A guide in Persian and English, at https://spirket.github.io/laravel-card-to-card/.

## 0.2.0

- The payment page shows every card whose phone is connected, each with a copy button. An amount is now for one payment on all the cards. Run `php artisan migrate` after the update.
- A new look for the payment page and the app, with a bar for the time that is left.
- The app asks the site for news every 20 seconds while it is open, and any waiting payment can be confirmed by hand.
- The app serves several shops. When two of them share a card, a deposit goes to the one that waits for its amount, and to a person when both do.
- A manager connects a phone with a QR code or a link. `Phones::link()` gives them for your own page or response, and `Phones::routes()` adds a ready page.
- A bank SMS that the app can't read waits in the app. A tap on its amount teaches the app the next ones.
- The automatic confirmation can be turned off in the app.
- The app has a lock with a pattern, a fingerprint, or a face.
- The app shows what stops the automatic confirmation of each shop, and how to put it right. A shop can be removed from the phone, which cuts the phone off at the site.
- `CARD_TO_CARD_LOGO` shows your logo on the pages and in the app.

## 0.1.0

The first version, for trying out: the gateway `card-to-card` for laravel-pardakht, its payment page, and the Android app that confirms payments from the bank's deposit SMS. It hasn't been used yet with a real bank SMS on a real phone.
