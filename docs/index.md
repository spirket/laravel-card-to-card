# Laravel Card to Card: automatic card to card payments for PHP, Golang, and Rust

Card to card payments for shops without a payment gateway, in Laravel PHP, Laravel Go (Golang), and Laravel Rust. The shop's own Android phone or iPhone reports the bank's deposit SMS, and the order is confirmed automatically. Free to use.

The bank texts you about each deposit. An app on your Android phone reads that SMS and tells your shop, so the order goes on without you.

- [Download the app](https://github.com/spirket/laravel-card-to-card/releases/download/app/card-to-card.apk)
- [Install Laravel Card to Card in PHP, Go, or Rust](https://spirket.github.io/laravel-card-to-card/install/index.md): Add the gateway, the tables, and the routes to your application, and add your first card with a seeder.
- [Install the Android app](https://spirket.github.io/laravel-card-to-card/app/index.md): Download the app on the phone that gets the bank's SMS, and set its lock pattern.
- [Connect an Android phone to your site](https://spirket.github.io/laravel-card-to-card/connect/index.md): Scan a QR code with the app, and choose the bank's SMS of each card.
- [Connect an iPhone without an app](https://spirket.github.io/laravel-card-to-card/iphone/index.md): Use an automation in Shortcuts to send the bank's SMS to your site.
- [Take a card to card payment in Laravel](https://spirket.github.io/laravel-card-to-card/pay/index.md): Start and verify a payment as with any other gateway, show it on your own page, and deliver the order once.
- [Confirm deposits in your own application](https://spirket.github.io/laravel-card-to-card/decide/index.md): Let the phone only report deposits, and confirm them in your own panel, with your access control and an audit log.
- [How a deposit is matched to its order](https://spirket.github.io/laravel-card-to-card/match/index.md): What identifies the payment of a deposit, and which deposits wait for a person.
- [Manage cards and phones in your admin panel](https://spirket.github.io/laravel-card-to-card/panel/index.md): Manage the cards, the phones, and the deposits with functions or a JSON API, with sample pages.
- [Daily use of the Android app](https://spirket.github.io/laravel-card-to-card/daily/index.md): What the app shows each day, and what to do with a deposit that it can't match.
- [Configure Laravel Card to Card](https://spirket.github.io/laravel-card-to-card/settings/index.md): Every setting, how your application provides it, and the tables of the package.
- [Security of the payments and the phones](https://spirket.github.io/laravel-card-to-card/safety/index.md): What leaves the phone, what the site stores, and what to do about a forged SMS or a lost phone.
- [Upgrade Laravel Card to Card](https://spirket.github.io/laravel-card-to-card/upgrade/index.md): The changes that your application needs for each new version.
- [Roadmap and contributing](https://spirket.github.io/laravel-card-to-card/notes/index.md): The planned features, what is open source, and how to contribute.
