# Laravel Card to Card: payments that confirm themselves, for PHP, Golang, and Rust

Card to card payments for shops without a payment gateway, in Laravel PHP, Laravel Go (Golang), and Laravel Rust. An Android app reads the bank's deposit SMS and confirms the order by itself. Free to use.

The bank texts you about each deposit. An app on your Android phone reads that SMS and tells your shop, so the order goes on without you.

- [Download the app](https://github.com/spirket/laravel-card-to-card/releases/download/app/card-to-card.apk)
- [Install the package in Laravel for PHP, Go, or Rust](https://spirket.github.io/laravel-card-to-card/install/index.md): Add the gateway, the tables, and the routes to your application, and your card with a seeder.
- [Install the app on the phone](https://spirket.github.io/laravel-card-to-card/app/index.md): Download the APK, open it, and draw a lock pattern.
- [Connect the phone to your site](https://spirket.github.io/laravel-card-to-card/connect/index.md): Scan a QR code, and show the app the bank's SMS of each card.
- [Connect an iPhone without an app](https://spirket.github.io/laravel-card-to-card/iphone/index.md): An automation in Shortcuts sends the bank's SMS to your site, which reads it.
- [Take a card to card payment in Laravel](https://spirket.github.io/laravel-card-to-card/pay/index.md): Start and verify as with any other gateway, and deliver the order once.
- [Confirm deposits in your own application](https://spirket.github.io/laravel-card-to-card/decide/index.md): The phone only reports, and your panel decides, with your access control and an audit log.
- [How a deposit finds its order](https://spirket.github.io/laravel-card-to-card/match/index.md): The amount says whose deposit it is, and a person decides what the amount can't.
- [Add cards and phones in your admin panel](https://spirket.github.io/laravel-card-to-card/panel/index.md): Functions and a JSON API for the cards and the phones, with sample pages.
- [Every day in the app](https://spirket.github.io/laravel-card-to-card/daily/index.md): What needs you is at the top. The rest confirms itself.
- [Settings of Laravel Card to Card](https://spirket.github.io/laravel-card-to-card/settings/index.md): Every setting, how your application gives it, and the tables.
- [What keeps the payments safe](https://spirket.github.io/laravel-card-to-card/safety/index.md): What leaves the phone, what doesn't, and what happens with a forged SMS or a lost phone.
- [Good to know before you use it](https://spirket.github.io/laravel-card-to-card/notes/index.md): What the three languages share, what is open source, and what comes next.
