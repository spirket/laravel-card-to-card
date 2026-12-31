# Changelog

## 1.0.0

The first stable version. From now on, only a new major version can break your code. Your code needs no change. It also works with laravel-pardakht 1.0.

- **Rust with MariaDB:** turning automatic confirmation on or off, or changing it from the phone, failed with an error of the database.
- **Go:** an SMS that is too long to be a bank's was still read when it had many spaces or invisible characters. It is skipped now, as in Rust and PHP.

## 0.8.1

Correct and fast in a shop that has been busy for a long time. You don't need to change anything.

- **A late transfer is much less likely to pay the order of another customer.** When all the amounts near a price were used in the last three days, the package chose any of them, even one that had just become free. Now it chooses the one that has been free the longest, and the amounts of customers who said that they paid come last. If your shop has more than about 300 orders a day at one price, also raise `max_extra`. A high `max_extra` no longer slows down the start of a payment in Go and Rust.
- The list of the deposits that wait for a decision, in the functions and in `GET /deposits`, read all of them to show the newest 100. It now stays fast in a large table.
- Two requests that start the same order at the same moment took two amounts for 15 minutes. Now they take one. In PHP, the second one gets `duplicate_order` in place of an error of the database. On PostgreSQL, it no longer cancels the transaction that your application started the payment in.
- On PostgreSQL, a deposit with a NUL character in the name of its sender or payer failed, and kept back the deposits that the phone sent with it. The character is now removed.
- PHP asks `settingsUsing()` once for all the deposits that a phone sends together.
- The guide said that the tables are the same in the three languages. Those of PHP differ, so an application in PHP can't share them with one in Go or Rust.
- The guide shows how to [delete old rows](https://spirket.github.io/laravel-card-to-card/settings/#prune).
- If you upgrade from a version before 0.7.2 and have millions of payments on PostgreSQL, run the migration that adds the two indexes at a quiet hour. No payment can start or be confirmed while it runs.

## 0.8.0

**An iPhone can confirm payments too,** without an app: an automation in Shortcuts sends the bank's SMS of a card to your site, and the package reads it. [The guide](https://spirket.github.io/laravel-card-to-card/iphone/) has the steps. A new migration adds two columns to the table of the phones, and the package needs it, so do these when you update:

1. Copy the migrations again and run them, with `php artisan vendor:publish --tag=card-to-card-migrations`, or `laravel card-to-card:publish migrations` in Go and Rust. In Go, add the line that the command shows.
2. If you have the sample pages and want the new one for the phones, copy `phones`, `phones.js`, and `style.css` again.

What is new:

- `CardToCard::pairIPhone()`, `PairIPhone` in Go, `pair_iphone` in Rust, `POST /iphones` in the API of your panel, and `card-to-card:pair --iphone=1`, where 1 is the card's ID, make the key of an iPhone.
- A phone has `iphone` and `last_sms`, also in the JSON of `GET /phones`.

## 0.7.2

**Faster with many payments:** a new migration adds two indexes to the table of payments. Without them the app's list of the last payments, and a decision about a payment by your own ID, read the whole table. When you update, copy the migrations again and run them, with `php artisan vendor:publish --tag=card-to-card-migrations`, or `laravel card-to-card:publish migrations` in Go and Rust. In Go, add the line that the command shows. The files that you have stay as they are, and the package works without the indexes too.

## 0.7.1

Works with laravel-pardakht 0.8 and 0.9 too, in PHP and Rust. In Go it already did. Your code needs no change for this package, but read what [the changelog of laravel-pardakht 0.9.0](https://github.com/spirket/laravel-pardakht/blob/main/CHANGELOG.md) asks when you update it.

## 0.7.0

The package only has an API now. It adds no table, route, or page by itself, and your application gives its settings. Do these when you update:

1. Copy the migrations with `php artisan vendor:publish --tag=card-to-card-migrations`, or `laravel card-to-card:publish migrations` in Go and Rust, and run them. They have their old names, so the tables that you have stay, and only the new columns are added. In Go, add the lines that the command shows to your list of migrations.
2. Add [the routes](https://spirket.github.io/laravel-card-to-card/install/#routes) of the phone and the customer. With the prefix `card-to-card`, or your old `CARD_TO_CARD_PATH`, the connected phones stay connected.
3. Move what you have in `CARD_TO_CARD_…` variables to `CardToCard::settingsUsing()` or `config/card-to-card.php`, or to `SettingsUsing` or `New` in Go, and `settings_using` or `with_config` in Rust. The variables are no longer read. In PHP, publish the config again if you have a copy.
4. Show the payment in your own page, or start with the sample: `--tag=card-to-card-views`, or `laravel card-to-card:publish views`. Set `pay_url` to its address.
5. In Rust, write `CardToCardServiceProvider::new()`, and `routes::<User>` with your own user.

What is new:

- One address gives the customer's page the cards, the exact amount, the time that is left, and the status.
- `confirm` set to `application`: the phone only reports, `DepositMatched` tells your application, and it decides with `CardToCard::confirm()` or `CardToCard::reject()`. The same functions are in Go and Rust.
- The API for your panel has the payments and deposits that wait, with their confirmation and rejection. Who decided, when, and why stays in the database.
- Each event has the whole deposit: the exact amount, the time, and the last four digits of the payer's card and their name, which are null when the SMS doesn't say them. This needs the newest version of the app.
- The settings are asked in each operation, so a change works without a restart, in Octane and queue workers too.
- The names of the tables and their connection are settings.
- A sample page for the deposits, and one command that copies all the samples.

What changed in the answers and events:

- `PUT /cards/1` answers with the card, and `DELETE` with the status 204, or 404 when there is no such card or phone.
- `DepositNeedsReview` and `PaymentConfirmed` have a `deposit` in place of the separate fields.
- A payment without `pay_url` has an empty redirect address.

## 0.6.0

The cards are only in the database now, and the manager's pages became an API. Do these when you update:

1. Move the cards from `.env` or the settings to [a seeder](https://spirket.github.io/laravel-card-to-card/install/#cards), and run `php artisan migrate`, or `laravel migrate` in Go and Rust, and then the seeder. The cards that a manager added in 0.5.0 stay.
2. Remove the shop in the app and connect it again, and choose the bank's SMS of each card. The cards have new ids, and the app still has the old ones. Do it when no payment is open, or confirm that payment by hand.
3. Replace `Phones::routes()` and `Cards::routes()`, `PhonesPage` and `CardsPage`, or `phones_page` and `cards_page` with the API below.

What is new:

- PHP has the facade `CardToCard`, with the functions that Go and Rust have: `cards`, `addCard`, `changeCard`, `removeCard`, `phones`, `pair`, `connected`, `revoke`, and more.
- A JSON API for your admin panel, with `CardToCard::routes()` in PHP, `Routes` in Go, and `routes` in Rust.
- The cards are cached, so a payment page doesn't read them from the database each time.
- The manager's pages are samples that you can copy, and no longer in the package.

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

- The app is ready to install, and always at the [same address](https://github.com/spirket/laravel-card-to-card/releases/download/app/card-to-card.apk). It is signed with one key, so a new version installs over the old one. Uninstall an app from before this version first.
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

The first version: the gateway `card-to-card` for laravel-pardakht, its payment page, and the Android app that confirms payments from the bank's deposit SMS.
