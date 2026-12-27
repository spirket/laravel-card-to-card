# Install the package in Laravel

Add the gateway to your application, and write your card.

It is a gateway named `card-to-card` for [laravel-pardakht](https://github.com/spirket/laravel-pardakht), so your code is the same as for Zarinpal or a bank. It works with PHP 8.1 or later and Laravel 10 to 13.

```shell
composer require spirket/laravel-card-to-card
php artisan migrate
```

Write your card in `.env`:

```ini
CARD_TO_CARD_CARD=6037991234567893
CARD_TO_CARD_HOLDER="سارا احمدی"
CARD_TO_CARD_BANK="بانک ملی"
CARD_TO_CARD_LOGO=https://shop.example/logo.png
```

The logo is optional. For more than one card, publish the settings with `php artisan vendor:publish --tag=card-to-card-config` and add each card to `cards`. The customer then chooses among those whose phone is connected.

Then [install the app](../app/index.md) on the phone that gets the bank's SMS, and [connect it](../connect/index.md). Until then the gateway takes no payment.

