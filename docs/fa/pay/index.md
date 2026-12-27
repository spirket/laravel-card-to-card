# گرفتن پرداخت کارت به کارت در لاراول

شروع و بازگشت مثل هر درگاه دیگر است. سفارش را فقط یک بار تحویل دهید.

شروع و بازگشت مثل [هر درگاه دیگر](https://github.com/spirket/laravel-pardakht#take-a-payment) است، با `gateway: 'card-to-card'`:


```php
use Negahi\Pardakht\Facades\Pardakht;
use Negahi\Pardakht\Money;
use Negahi\Pardakht\Order as PaymentOrder;

$payment = Pardakht::start(new PaymentOrder(
    id: (string) Str::ulid(), // برای هر تلاش یک id جدید
    amount: Money::toman(250_000),
    callbackUrl: route('payments.callback', $order),
    gateway: 'card-to-card',
));
$order->update(['payment' => $payment->toArray()]);

return Pardakht::redirect($payment);
```


مشتری مبلغ دقیق و کارت‌ها را با دکمه‌ی کپی می‌بیند، همراه زمانی که مانده است:

<p><img src="https://spirket.github.io/laravel-card-to-card/images/pay-page.webp" alt="صفحه‌ی پرداخت با مبلغ و دو کارت" width="280"></p>

## تحویل سفارش

مشتری ممکن است قبل از تأیید واریز صفحه را ببندد. پس سفارش را در این رویداد هم تحویل دهید:


```php
use Illuminate\Support\Facades\Event;
use Negahi\CardToCard\Events\PaymentConfirmed;
use Negahi\Pardakht\Facades\Pardakht;
use Negahi\Pardakht\Payment;

Event::listen(function (PaymentConfirmed $event) {
    // $event->paymentId همان id است که به Pardakht::start دادید.
    $order = Order::where('payment->id', $event->paymentId)->firstOrFail();
    $payment = Pardakht::verify(Payment::fromArray($order->payment), null);
    // پرداخت را ذخیره کنید و سفارش را یک بار تحویل دهید.
});
```


رویداد `DepositNeedsReview` خبر می‌دهد که واریزی در برنامه منتظر تصمیم شماست.

