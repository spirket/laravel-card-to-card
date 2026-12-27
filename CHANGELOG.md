# Changelog

## 0.4.0

- Several cards in `.env`: `CARD_TO_CARD_CARD_2`, `CARD_TO_CARD_HOLDER_2`, and `CARD_TO_CARD_BANK_2` for the second, and so on up to `_20`. In PHP, publish the settings again if you have published them before.
- An account number and a Sheba for each card, with `CARD_TO_CARD_ACCOUNT` and `CARD_TO_CARD_SHEBA`. The payment page shows them under the card, each with a copy button.
- An amount that another payment had in the last three days is used only when no other is free, so a transfer that comes late can't pay for somebody else's order.

## 0.3.0

- The package is ready for Laravel Go (`go get github.com/spirket/laravel-card-to-card`) and Laravel Rust (`cargo add laravel-card-to-card`), with the same gateway, payment page, and page for the phones as in PHP. The same app works with all three.
- The PHP package installs with every version of laravel-pardakht from 0.3 to 0.7.
- The guide has the code of each language, and you choose the one to read.

## 0.2.1

- The app is ready to install, and always at the [same address](https://github.com/spirket/laravel-card-to-card/releases/download/app/card-to-card.apk). It is signed with one key, so a new version installs over the old one. Uninstall a test version first.
- The app's source moved out of this repository. The package stays open source.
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
