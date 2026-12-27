# Changelog

## 0.6.0

The cards are only in the database now, and the manager's pages became an API. Do these when you update:

1. Move the cards from `.env` or the settings to [a seeder](https://spirket.github.io/laravel-card-to-card/install/#cards), and run `php artisan migrate`, or `laravel migrate` in Go and Rust, and then the seeder. The cards that a manager added in 0.5.0 stay.
2. Remove the shop in the app and connect it again, and choose the bank's SMS of each card. The cards have new ids, and the app still has the old ones. Do it when no payment is open, or confirm that payment by hand.
3. Replace `Phones::routes()` and `Cards::routes()`, `PhonesPage` and `CardsPage`, or `phones_page` and `cards_page` with the API below.

What is new:

- PHP has the facade `CardToCard`, with the functions that Go and Rust have: `cards`, `addCard`, `changeCard`, `removeCard`, `phones`, `pair`, `connected`, `revoke`, and more.
- A JSON API for your admin panel, with `CardToCard::routes()` in PHP, `Routes` in Go, and `routes` in Rust.
- The cards are cached, so a payment page doesn't read them from the database each time.
- The manager's pages are [samples](https://github.com/spirket/laravel-card-to-card/tree/main/examples/admin) that you can copy, and no longer in the package.

What is gone: `CARD_TO_CARD_CARD`, `CARD_TO_CARD_HOLDER`, `CARD_TO_CARD_BANK`, `CARD_TO_CARD_ACCOUNT`, `CARD_TO_CARD_SHEBA`, and `CARD_TO_CARD_APP_URL`, the cards of the settings, and the classes `Phones` and `Cards` for your own code in PHP.

## 0.5.0

Run `php artisan migrate`, or `laravel migrate` in Go and Rust, after the update.

- The manager adds, changes, and removes cards on a page of your admin panel, as many as the shop has. Add it with `Cards::routes()` in PHP, `CardsPage` in Go, and `cards_page` in Rust. No card in `.env` is needed then.
- A new card shows up in the app by itself, and customers see it when the bank's SMS of it is chosen there.
- A phone that still has the SMS of a card that was removed keeps working for the others. Before, the site refused it until the SMS was forgotten in the app.
- A site without any card starts, and the gateway takes no payment until it has a card and a phone.

## 0.4.0

- The package is ready for Laravel Go (`go get github.com/spirket/laravel-card-to-card`) and Laravel Rust (`cargo add laravel-card-to-card`), with the same gateway, payment page, and page for the phones as in PHP. The same app works with all three.
- The PHP package installs with every version of laravel-pardakht from 0.3 to 0.7.
- The guide has the code of each language, and you choose the one to read.
- An account number and a Sheba for each card, with `CARD_TO_CARD_ACCOUNT` and `CARD_TO_CARD_SHEBA`. The payment page shows them under the card, each with a copy button.
- An amount that another payment had in the last three days is used only when no other is free, so a transfer that comes late can't pay for somebody else's order.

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
