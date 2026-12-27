# Card to card payments for Laravel

Card to card (کارت به کارت) payments that confirm themselves, for shops without a payment gateway. An app on the shop's Android phone reads the bank's deposit SMS and tells the site. The money goes straight to the shop's account, and no other server is involved. [راهنمای فارسی](README.fa.md)

> [!WARNING]
> This is a first version for trying out. It hasn't been used yet with a real bank SMS on a real phone. Its tests use messages written after the usual forms of Iranian banks. Try it with small payments to your own card first, and please [send us](https://github.com/spirket/laravel-card-to-card/issues) an SMS that it reads wrong, with your numbers changed.

- Each payment gets 1 to 999 tomans more than its order, never less. No other payment of the card gets the same amount for 15 minutes.
- The customer has 10 minutes. The next 5 are for an SMS that comes late.
- The time of the SMS decides, not the time it reached the site, so a phone that was offline loses nothing.
- A deposit that fits no payment waits in the app, where the shop picks its order.

It is a gateway named `card-to-card` for [laravel-pardakht](https://github.com/spirket/laravel-pardakht), so your code is the same as for Zarinpal or a bank. It works with PHP 8.1 or later and Laravel 10 to 13.

## Install

```shell
composer require spirket/laravel-card-to-card
php artisan migrate
```

```ini
CARD_TO_CARD_CARD=6037991234567893
CARD_TO_CARD_HOLDER="سارا احمدی"
CARD_TO_CARD_BANK="بانک ملی"
```

With several cards, the customer chooses which one to pay to. For them and the other settings, publish the settings with `php artisan vendor:publish --tag=card-to-card-config`. The payment page is published with `--tag=card-to-card-views`.

## Connect the phone

1. [Build the app](app/README.md) with Docker, and install the APK on the phone that gets the bank's SMS (Android 8 or later).
2. Run `php artisan card-to-card:pair "Shop phone"`, and enter its address and code in the app within 10 minutes. The site needs HTTPS.
3. Allow the app to read SMS, and pick the bank's SMS of each card.

`php artisan card-to-card:phones` lists the phones, and `--revoke=1` cuts off a lost one. While no phone is connected, or the phone was silent for 60 minutes, the gateway takes no new payment.

## Take a payment

Start and verify as with [any other gateway](https://github.com/spirket/laravel-pardakht#take-a-payment), with `gateway: 'card-to-card'`:

```php
use Negahi\Pardakht\Facades\Pardakht;
use Negahi\Pardakht\Money;
use Negahi\Pardakht\Order as PaymentOrder;

$payment = Pardakht::start(new PaymentOrder(
    id: (string) Str::ulid(), // a new one for each try
    amount: Money::toman(250_000),
    callbackUrl: route('payments.callback', $order),
    gateway: 'card-to-card',
));
$order->update(['payment' => $payment->toArray()]);

return Pardakht::redirect($payment);
```

The customer may close the page before the deposit is confirmed, so deliver the order in this event too:

```php
use Illuminate\Support\Facades\Event;
use Negahi\CardToCard\Events\PaymentConfirmed;
use Negahi\Pardakht\Facades\Pardakht;
use Negahi\Pardakht\Payment;

Event::listen(function (PaymentConfirmed $event) {
    // $event->paymentId is the id that you gave to Pardakht::start.
    $order = Order::where('payment->id', $event->paymentId)->firstOrFail();
    $payment = Pardakht::verify(Payment::fromArray($order->payment), null);
    // Save the payment, and deliver the order once.
});
```

`DepositNeedsReview` tells you that a deposit waits in the app for a person.

## Safety

- The key that signs a phone's requests never leaves the phone. The site has only its public half.
- Only the amount, time, and sender of a deposit SMS go to your site, with whether its balance is right. No other SMS leaves the phone.
- The sender of an SMS can be forged. So a deposit whose balance doesn't follow from the SMS before it waits for a person. Set `CARD_TO_CARD_REVIEW_ABOVE`, in tomans, to have large payments always wait.

## Development

| Folder | Has |
| --- | --- |
| `php/` | The Laravel package. Its settings are in `php/config/card-to-card.php` |
| `app/` | The app for the phone, in Flutter and Kotlin |

```shell
composer install && composer test && composer analyse
docker build --target test app
```

Set `CARD_TO_CARD_TEST_DATABASE_URL` to run the PHP tests on PostgreSQL or MySQL. Versions for Laravel Go and Laravel Rust, and the app for iPhone, are planned.

## License

[MIT](LICENSE)
