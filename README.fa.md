<div dir="rtl">

# کارت به کارت برای لاراول

پرداخت کارت به کارت که خودش تأیید می‌شود، برای فروشگاهی که درگاه ندارد. برای Laravel Go، Laravel Rust و لاراول PHP. برنامه‌ای روی گوشی اندروید فروشنده پیامک واریز بانک را می‌خواند و به سایت خبر می‌دهد. پول مستقیم به حساب فروشنده می‌رود و سرور واسطی در کار نیست.

- [دانلود برنامه](https://github.com/spirket/laravel-card-to-card/releases/download/app/card-to-card.apk)
- [راهنمای کامل](https://spirket.github.io/laravel-card-to-card/fa/)
- [English](README.md)

**این نسخه‌ی اول، برای امتحان است. هنوز با پیامک واقعی بانک روی گوشی واقعی آزمایش نشده است.** اول با چند واریز کم به کارت خودتان امتحانش کنید. اگر پیامکی را اشتباه خواند، آن را با عددهای عوض‌شده در [گیت‌هاب](https://github.com/spirket/laravel-card-to-card/issues) بفرستید.

<a name="install"></a>

## نصب

این پکیج یک درگاه به نام `card-to-card` به [laravel-pardakht](https://github.com/spirket/laravel-pardakht) اضافه می‌کند. پس کد شما همان کد زرین‌پال یا درگاه بانک است.

</div>

```shell go
go get github.com/spirket/laravel-card-to-card
```

```shell rust
cargo add laravel-pardakht laravel-card-to-card
```

```shell php
composer require spirket/laravel-card-to-card
php artisan migrate
```

<div dir="rtl">

در Go و Rust، درگاه و پکیج آن را در برنامه‌ی خود بنویسید و بعد `laravel migrate` را اجرا کنید:

</div>

```go
// bootstrap/app.go
import (
	cardtocard "github.com/spirket/laravel-card-to-card"
	pardakht "github.com/spirket/laravel-pardakht"
)

cards := cardtocard.New()

laravel.Options{
	Packages: []laravel.Package{pardakht.New(cards), cards},
}
```

```rust
// src/app.rs
use laravel_card_to_card::{CardToCard, CardToCardServiceProvider};
use laravel_pardakht::PardakhtServiceProvider;

Application::configure().with_providers(|providers| {
    providers.add(PardakhtServiceProvider::new().gateway(CardToCard));
    providers.add(CardToCardServiceProvider);
})
```

<div dir="rtl">

با Laravel Go نسخه‌ی 0.5 به بالا، Laravel Rust نسخه‌ی 0.6 به بالا، و لاراول ۱۰ تا ۱۳ با PHP 8.1 به بالا کار می‌کند.

کارت خود را در `.env` بنویسید:

</div>

```ini
CARD_TO_CARD_CARD=6037991234567893
CARD_TO_CARD_HOLDER="سارا احمدی"
CARD_TO_CARD_BANK="بانک ملی"
CARD_TO_CARD_LOGO=https://shop.example/logo.png
```

<div dir="rtl">

لوگو اختیاری است. بعد [برنامه را نصب کنید](#app)، روی گوشی‌ای که پیامک بانک به آن می‌آید، و [آن را وصل کنید](#connect). تا آن موقع این درگاه پرداختی نمی‌گیرد.

<a name="cards"></a>

### بیش از یک کارت

در `.env` یک کارت جا می‌شود. کارت‌های بیشتر را مدیر فروشگاه می‌تواند [از پنل مدیریت](#panel-cards) اضافه کند، به هر تعداد و بدون تغییر کد. در این حالت به کارت `.env` هم نیازی نیست.

یا در تنظیمات یک فهرست بنویسید: هر کارت یک سطر، با یک نام کوتاه که هیچ‌وقت عوض نمی‌شود. این فهرست جای کارت `.env` را می‌گیرد:

</div>

```go
// bootstrap/app.go
cards := cardtocard.New(func(config *cardtocard.Config) {
	config.Cards = []cardtocard.Card{
		{ID: "melli", Number: "6037991234567893", Holder: "سارا احمدی", Bank: "بانک ملی"},
		{ID: "mellat", Number: "6104331234567890", Holder: "سارا احمدی", Bank: "بانک ملت"},
	}
})
```

```rust
// src/app.rs
.with_config(|config, _env| {
    config.section_mut::<CardToCardConfig>().cards = [
        ("melli", "6037991234567893", "بانک ملی"),
        ("mellat", "6104331234567890", "بانک ملت"),
    ]
    .map(|(id, number, bank)| Card {
        id: id.into(),
        number: number.into(),
        holder: "سارا احمدی".into(),
        bank: bank.into(),
        ..Default::default()
    })
    .into();
})
```

```php
// config/card-to-card.php
'cards' => [
    'melli' => ['number' => '6037991234567893', 'holder' => 'سارا احمدی', 'bank' => 'بانک ملی'],
    'mellat' => ['number' => '6104331234567890', 'holder' => 'سارا احمدی', 'bank' => 'بانک ملت'],
],
```

<div dir="rtl">

در PHP اول دستور `php artisan vendor:publish --tag=card-to-card-config` این فایل را می‌سازد. مشتری از بین کارت‌هایی که گوشی‌شان وصل است یکی را انتخاب می‌کند.

<a name="account"></a>

### شماره حساب و شبا

بعضی مشتری‌ها ترجیح می‌دهند به حساب واریز کنند. هر دو اختیاری هستند:

</div>

```ini
CARD_TO_CARD_ACCOUNT=0101234567001
CARD_TO_CARD_SHEBA=IR110620000000123456789012
```

<div dir="rtl">

در فهرست، هر کارت می‌تواند `account` و `sheba` خودش را داشته باشد (در Go، `Account` و `Sheba`). صفحه‌ی پرداخت آن‌ها را زیر کارت، با دکمه‌ی کپی نشان می‌دهد. پول به همان حساب می‌آید، پس همان پیامک تأییدش می‌کند. ولی انتقال با شبا گاهی چند ساعت طول می‌کشد. واریزی که بعد از ۱۵ دقیقه برسد در برنامه می‌ماند تا سفارشش را دستی تأیید کنید.

<a name="app"></a>

## برنامه‌ی گوشی

برنامه آماده‌ی نصب است و به اندروید ۸ یا بالاتر نیاز دارد.

1. روی گوشی‌ای که پیامک بانک به آن می‌آید، [card-to-card.apk](https://github.com/spirket/laravel-card-to-card/releases/download/app/card-to-card.apk) را دانلود کنید.
2. فایل را باز کنید. اندروید یک بار می‌پرسد که مرورگر اجازه‌ی نصب برنامه دارد یا نه. اجازه بدهید.
3. برنامه را باز کنید و یک الگوی قفل بکشید. از آن به بعد برنامه با همین الگو، یا با اثر انگشت و چهره‌ی گوشی، باز می‌شود.

اگر گوشی اجازه‌ی خواندن پیامک را نداد، در تنظیمات اندروید صفحه‌ی همین برنامه را باز کنید، سه‌نقطه‌ی بالای صفحه را بزنید و «Allow restricted settings» یا «اجازه‌ی تنظیمات محدود» را انتخاب کنید. نسخه‌های جدید اندروید برای برنامه‌ای که از فروشگاه نیامده این را می‌خواهند.

برای به‌روزرسانی، فایل جدید را روی برنامه‌ی قبلی نصب کنید. فروشگاه‌ها در برنامه می‌مانند. اگر قبلاً نسخه‌ی آزمایشی را نصب کرده‌اید، اول آن را حذف کنید و بعد گوشی را دوباره وصل کنید.

<a name="connect"></a>

## اتصال گوشی

این دستور را روی سایت اجرا کنید و کد QR آن را تا ۱۰ دقیقه بعد با برنامه اسکن کنید. سایت باید HTTPS داشته باشد.

</div>

```shell go rust
laravel card-to-card:pair "گوشی فروشگاه"
```

```shell php
php artisan card-to-card:pair "گوشی فروشگاه"
```

<div dir="rtl">

بعد پیامک بانک هر کارت را در برنامه نشان دهید. فهرست پیامک‌ها از گوشی بیرون نمی‌رود.

<p><img src="docs/images/app-choose-sms.webp" alt="برنامه می‌پرسد کدام پیامک واریز به کارت است" width="240"> <img src="docs/images/app-reading.webp" alt="برنامه مبلغی را که از پیامک خوانده نشان می‌دهد" width="240"></p>

یک گوشی می‌تواند برای چند فروشگاه کار کند، حتی اگر کارتشان یکی باشد. هر فروشگاه را به همین روش وصل کنید.

دستور `card-to-card:phones` گوشی‌ها را نشان می‌دهد و با `--revoke=1` گوشی گم‌شده قطع می‌شود.

<a name="panel"></a>

## پنل مدیریت شما

پکیج یک صفحه‌ی آماده دارد که مدیر در آن بدون دستور، گوشی وصل یا قطع می‌کند. آن را پشت دسترسی مدیر بگذارید که اینجا `ManageShop` است:

</div>

```go
// routes/web.go
route.Prefix("/admin/phones").Middleware(auth.Authenticate{}, middleware.ManageShop{}).Group(cardtocard.PhonesPage)
```

```rust
// src/routes/web.rs
route
    .prefix("/admin/phones")
    .middleware(Authenticate)
    .middleware(ManageShop)
    .group(laravel_card_to_card::phones_page);
```

```php
// routes/web.php
use Negahi\CardToCard\Phones;

Route::middleware(['auth', 'can:manage-shop'])->group(fn () => Phones::routes('admin/phones'));
```

<div dir="rtl">

**هر کس این صفحه را باز کند می‌تواند پرداخت‌ها را تأیید کند.** اگر مشتری‌ها هم در سایت حساب دارند، ورود به حساب به‌تنهایی کافی نیست.

<p><img src="docs/images/connect-page.webp" alt="صفحه‌ی اتصال با کد QR، آدرس و کد" width="560"></p>

<a name="panel-cards"></a>

### کارت‌ها در پنل

در این صفحه مدیر کارت اضافه می‌کند، تغییر می‌دهد و برمی‌دارد:

</div>

```go
// routes/web.go
route.Prefix("/admin/cards").Middleware(auth.Authenticate{}, middleware.ManageShop{}).Group(cardtocard.CardsPage)
```

```rust
// src/routes/web.rs
route
    .prefix("/admin/cards")
    .middleware(Authenticate)
    .middleware(ManageShop)
    .group(laravel_card_to_card::cards_page);
```

```php
// routes/web.php
use Negahi\CardToCard\Cards;

Route::middleware(['auth', 'can:manage-shop'])->group(fn () => Cards::routes('admin/cards'));
```

<div dir="rtl">

**هر کس این صفحه را باز کند تعیین می‌کند پول مشتری‌ها کجا برود.** فقط مدیرهای فروشگاه را راه بدهید.

<p><img src="docs/images/cards-page.webp" alt="صفحه‌ی کارت‌ها، با فهرست و فرم کارت تازه" width="560"></p>

کارت تازه خودش در برنامه‌ی گوشی پیدا می‌شود و برنامه پیامک بانکش را می‌خواهد. مشتری‌ها کارت را بعد از آن می‌بینند. کارتی که برداشته شود پرداخت تازه‌ای نمی‌گیرد، ولی واریزی که در راه بوده باز هم تأیید می‌شود. کارت‌های `.env` و تنظیمات هم در این فهرست هستند، ولی فقط خودتان می‌توانید آن‌ها را در کد عوض کنید.

برای صفحه‌ی خودتان، در Go از `Cards`، `AddCard`، `ChangeCard` و `RemoveCard`، در Rust از `cards`، `add_card`، `change_card` و `remove_card`، و در PHP از `all`، `add`، `change` و `remove` روی `app(Cards::class)` استفاده کنید.

<a name="own-page"></a>

### صفحه‌ی خودتان

لینک اتصال گوشی را خودتان بسازید و هر بخشش را که خواستید نشان دهید:

</div>

```go
link, err := cardtocard.Pair(r, "گوشی فروشگاه")
if err != nil {
	return web.Fail(err)
}

link.QR()  // کد QR به شکل SVG
link.URL() // لینکی که برنامه را روی همان گوشی باز می‌کند
link.Code  // برای نوشتن در برنامه، همراه link.Address

return web.JSON(link).WithHeader("Cache-Control", "no-store") // همه‌ی این‌ها و expires_at
```

```rust
let link = laravel_card_to_card::pair("گوشی فروشگاه").await?;

link.qr()?; // کد QR به شکل SVG
link.url(); // لینکی که برنامه را روی همان گوشی باز می‌کند
link.code;  // برای نوشتن در برنامه، همراه link.address

Ok(Json(link).with_header("cache-control", "no-store").into_response()) // همه‌ی این‌ها و expires_at
```

```php
$link = app(Phones::class)->link('گوشی فروشگاه');

$link->qr();   // کد QR به شکل SVG
$link->url();  // لینکی که برنامه را روی همان گوشی باز می‌کند
$link->code;   // برای نوشتن در برنامه، همراه $link->address

return response()->json($link)->header('Cache-Control', 'no-store'); // همه‌ی این‌ها و expires_at
```

<div dir="rtl">

لینک یک بار و تا ۱۰ دقیقه کار می‌کند. تابع `Connected` در Go، `connected` در Rust و `app(Phones::class)->connected($link->phone)` در PHP می‌گویند که گوشی وصل شده است یا نه.

<a name="look"></a>

### تغییر ظاهر

نسخه‌ی خودتان از هر صفحه را در `resources/views/vendor/card-to-card` بگذارید تا به جای صفحه‌ی پکیج بیاید: `pay` برای مشتری، و `phones` و `cards` برای مدیر.

- **Go:** دستور `laravel vendor:publish card-to-card pay` فایل `pay.html` را کپی می‌کند.
- **Rust:** فایل `pay.html` را از [صفحه‌های کریت](https://github.com/spirket/laravel-card-to-card/tree/main/rust/views) کپی کنید.
- **PHP:** دستور `php artisan vendor:publish --tag=card-to-card-views` فایل‌های `pay.blade.php`، `phones.blade.php` و `cards.blade.php` را کپی می‌کند.

<a name="pay"></a>

## گرفتن پرداخت

شروع و بازگشت مثل [هر درگاه دیگر](https://github.com/spirket/laravel-pardakht#take-a-payment) است، با درگاه `card-to-card`:

</div>

```go
payment, err := pardakht.Start(r, pardakht.Order{
	ID:          rand.Text(), // برای هر تلاش یک id جدید
	Amount:      pardakht.Toman(250_000),
	CallbackURL: back,
	Gateway:     "card-to-card",
})
if err != nil {
	return web.Fail(err)
}
if err := model.Update(r, &order, db.Values{"payment": payment}); err != nil {
	return web.Fail(err)
}

return pardakht.Redirect(payment)
```

```rust
let payment = laravel_pardakht::start(laravel_pardakht::Order {
    id: Uuid::now_v7().to_string(), // برای هر تلاش یک id جدید
    amount: Money::toman(250_000),
    callback_url: route!(callback, order.id)?,
    gateway: "card-to-card".to_owned(),
    ..Default::default()
})
.await?;
update!(order { payment: Some(Json(payment.clone())) }).await?;

Ok(redirect(&payment))
```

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

<div dir="rtl">

مشتری مبلغ دقیق و کارت‌ها را با دکمه‌ی کپی می‌بیند، همراه زمانی که مانده است:

<p><img src="docs/images/pay-page.webp" alt="صفحه‌ی پرداخت با مبلغ و دو کارت" width="280"></p>

<a name="deliver"></a>

### تحویل سفارش

مشتری ممکن است قبل از تأیید واریز صفحه را ببندد. پس سفارش را در این رویداد هم تحویل دهید:

</div>

```go
// listeners/deliver_order.go
func DeliverOrder(ctx context.Context, event cardtocard.PaymentConfirmed) error {
	// event.PaymentID همان id است که به pardakht.Start دادید.
	order, err := model.Query[models.Order]().WhereEq("payment->id", event.PaymentID).First(ctx)
	if err != nil {
		return err
	}
	payment, err := pardakht.Verify(ctx, order.Payment.V, nil)
	if err != nil {
		return err
	}
	// پرداخت را ذخیره کنید و سفارش را یک بار تحویل دهید.
}
```

```rust
// src/listeners/deliver_order.rs
#[listener]
pub async fn deliver_order(event: Event<PaymentConfirmed>) -> laravel::Result<()> {
    // event.payment_id همان id است که به laravel_pardakht::start دادید.
    let order = Order::query()
        .filter(Order::payment.path("id").eq(event.payment_id.as_str()))
        .first_or_fail()
        .await?;
    let started = order.payment.as_deref().cloned().unwrap_or_default();
    let payment = verify(&started, None).await?;
    // پرداخت را ذخیره کنید و سفارش را یک بار تحویل دهید.
}
```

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

<div dir="rtl">

رویداد `DepositNeedsReview` خبر می‌دهد که واریزی در برنامه منتظر تصمیم شماست.

<a name="match"></a>

## تشخیص واریز

به مبلغ هر سفارش ۱ تا ۹۹۹ تومان اضافه می‌شود و هیچ‌وقت چیزی کم نمی‌شود. تا ۱۵ دقیقه هیچ پرداخت دیگری همان مبلغ را نمی‌گیرد. پس خود مبلغ نشان می‌دهد واریز برای کیست.

| اتفاق | کاری که پکیج می‌کند |
| --- | --- |
| مشتری مبلغ دقیق را واریز می‌کند | پرداخت خودش تأیید می‌شود |
| پیامک بعد از ۱۰ دقیقه‌ی مشتری می‌رسد | تا ۱۵ دقیقه از شروع، باز هم تأیید می‌شود |
| گوشی اینترنت نداشته است | زمان پیامک ملاک است، نه زمان رسیدن آن به سایت. وقتی گوشی وصل شود واریز فرستاده می‌شود |
| مشتری مبلغ را گرد می‌کند | واریز در برنامه می‌ماند تا سفارشش را انتخاب کنید |
| موجودی پیامک با پیامک قبلی نمی‌خواند | واریز منتظر شما می‌ماند، چون پیامک شاید جعلی باشد |
| مبلغ از سقفی که گذاشته‌اید بیشتر است | همیشه منتظر شما می‌ماند |

وقتی گوشی‌ای وصل نیست، یا گوشی ۶۰ دقیقه خبری نداده، درگاه پرداخت تازه نمی‌گیرد. پس مشتری وقتی کسی متوجه نمی‌شود پولی واریز نمی‌کند.

<a name="daily"></a>

## کار هر روز با برنامه

<p><img src="docs/images/app-home.webp" alt="کارهای شما و پرداخت‌های منتظر" width="240"> <img src="docs/images/app-deposit.webp" alt="واریز بدون سفارش و سفارش‌هایی که شاید برای آن‌ها باشد" width="240"> <img src="docs/images/app-unread.webp" alt="با زدن روی مبلغ، برنامه پیامک جدید را یاد می‌گیرد" width="240"></p>

- **کار شما** بالای صفحه است: واریز بدون سفارش، پیامکی که خوانده نشده، یا اجازه‌ای که لازم است.
- **تأیید دستی** هر پرداخت منتظر، وقتی پولش را در حساب می‌بینید.
- **یاد دادن پیامک جدید** با زدن روی مبلغ آن. پیامک‌های بعدی به همین شکل خودکار خوانده می‌شوند.
- **خاموش کردن تأیید خودکار** هر فروشگاه، اگر می‌خواهید هر واریز را خودتان تأیید کنید.
- **سلامت** هر فروشگاه نشان می‌دهد چه چیزی جلوی تأیید خودکار را گرفته، با دکمه‌ای برای درست کردنش.

<a name="settings"></a>

## تنظیمات

هر کدام یک متغیر در `.env` دارد:

| متغیر | مقدار پیش‌فرض | کارش |
| --- | --- | --- |
| `CARD_TO_CARD_SHOP` | اسم برنامه‌ی لاراول | اسم فروشگاه در صفحه‌ی پرداخت و برنامه |
| `CARD_TO_CARD_LOGO` | ندارد | آدرس یک لوگوی مربع |
| `CARD_TO_CARD_MINUTES` | 10 | مهلت پرداخت مشتری، به دقیقه |
| `CARD_TO_CARD_RESERVE_MINUTES` | 15 | تا چند دقیقه پرداخت دیگری همان مبلغ را نمی‌گیرد |
| `CARD_TO_CARD_MAX_EXTRA` | 999 | بیشترین مبلغی که به سفارش اضافه می‌شود، به تومان |
| `CARD_TO_CARD_REVIEW_ABOVE` | ندارد | پرداخت از این مبلغ به بالا همیشه منتظر شما می‌ماند، به تومان |
| `CARD_TO_CARD_CHECK_BALANCE` | `true` | واریزی که موجودی‌اش با پیامک قبلی نمی‌خواند منتظر بماند یا نه |
| `CARD_TO_CARD_PHONE_TIMEOUT` | 60 | بعد از چند دقیقه بی‌خبری از گوشی، درگاه پرداخت تازه نمی‌گیرد |
| `CARD_TO_CARD_APP_URL` | صفحه‌ی برنامه در همین راهنما | لینک دانلود برنامه در صفحه‌ی مدیر |
| `CARD_TO_CARD_PATH` | `card-to-card` | آدرس صفحه‌ی پرداخت در سایت شما |

متغیرهای کارت‌ها در صفحه‌ی [نصب](#install) هستند. الگوی پیامک‌های غیرمعمول در کد تنظیم می‌شود: `SMSPatterns` در Go، و `sms_patterns` در Rust و در `config/card-to-card.php`. این فایل را در PHP دستور `php artisan vendor:publish --tag=card-to-card-config` می‌سازد. در Go و Rust تنظیمات را این‌طور تغییر دهید:

</div>

```go
// bootstrap/app.go
cards := cardtocard.New(func(config *cardtocard.Config) {
	config.SMSPatterns = []string{`variz (?<amount>\d+) (?<unit>rial|toman)`}
})
```

```rust
// src/app.rs
.with_config(|config, _env| {
    config.section_mut::<CardToCardConfig>().sms_patterns =
        vec![r"variz (?<amount>\d+) (?<unit>rial|toman)".to_owned()];
})
```

<div dir="rtl">

<a name="safety"></a>

## امنیت

- کلید امضای هر گوشی از آن بیرون نمی‌آید. سایت فقط کلید عمومی را دارد.
- از پیامک واریز فقط مبلغ، زمان، فرستنده و درست بودن موجودی به سایت شما می‌رود. پیامک‌های دیگر از گوشی بیرون نمی‌روند.
- برنامه با الگو، یا اثر انگشت و چهره‌ی گوشی، باز می‌شود و یک دقیقه بعد از خروج قفل می‌شود. این قفل فقط برنامه را می‌بندد. پیامک‌های بانک در برنامه‌ی پیامک گوشی هم هستند، پس خود گوشی را هم قفل کنید.
- شماره‌ی فرستنده‌ی پیامک را می‌شود جعل کرد. برای همین اگر موجودی پیامک با پیامک قبلی نخواند، پرداخت منتظر فروشنده می‌ماند. برای اینکه مبلغ‌های زیاد همیشه دستی تأیید شوند، `CARD_TO_CARD_REVIEW_ABOVE` را تنظیم کنید.
- گوشی گم‌شده را با دستور `card-to-card:phones --revoke=1` یا در صفحه‌ی مدیر قطع کنید.

<a name="notes"></a>

## خوب است بدانید

- تست‌ها با پیامک‌هایی انجام شده‌اند که از روی شکل معمول پیامک بانک‌های ایران نوشته شده‌اند. هنوز پیامک واقعی هیچ بانکی امتحان نشده است.
- برنامه برای اندروید است. برنامه‌ی آیفون در برنامه‌ی کار است. عکس رسید مشتری، فهرست پرداخت‌ها با فیلتر و گزارش ماهانه هم همین‌طور.
- هر سه زبان جدول‌ها و صفحه‌ی پرداخت یکسانی دارند و برنامه‌ی گوشی با هر سه کار می‌کند.
- پکیج متن‌باز است. برنامه‌ی گوشی رایگان است و کد آن عمومی نیست.
- برای کار روی خود پکیج، [CONTRIBUTING.md](https://github.com/spirket/laravel-card-to-card/blob/main/CONTRIBUTING.md) را بخوانید.

## مجوز

[MIT](LICENSE)

</div>
