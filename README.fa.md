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

<a name="cards"></a>

### کارت شما

کارت‌ها در دیتابیس شما هستند. برای کارت اول یک seeder بنویسید:

</div>

```go
// database/seeders/cards.go، و {Name: "cards", Run: cards} در فهرست seeders.go
func cards(ctx context.Context) error {
	have, err := cardtocard.Cards(ctx)
	if err != nil || len(have) > 0 {
		return err
	}
	_, err = cardtocard.AddCard(ctx, cardtocard.Card{Number: "6037991234567893", Holder: "سارا احمدی", Bank: "بانک ملی"})

	return err
}
```

```rust
// database/seeders/cards.rs، و "mod cards;" در mod.rs
use laravel::db::seeder;
use laravel_card_to_card::Card;

#[seeder]
pub async fn cards() -> laravel::Result<()> {
    if laravel_card_to_card::cards().await?.is_empty() {
        laravel_card_to_card::add_card(Card {
            number: "6037991234567893".into(),
            holder: "سارا احمدی".into(),
            bank: "بانک ملی".into(),
            ..Default::default()
        })
        .await??;
    }

    Ok(())
}
```

```php
// database/seeders/CardSeeder.php
namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Negahi\CardToCard\Facades\CardToCard;

class CardSeeder extends Seeder
{
    public function run(): void
    {
        if (CardToCard::cards() === []) {
            CardToCard::addCard('6037991234567893', 'سارا احمدی', 'بانک ملی');
        }
    }
}
```

```shell go rust
laravel db:seed cards
```

```shell php
php artisan db:seed --class=CardSeeder
```

<div dir="rtl">

اگر کارتی از قبل باشد این seeder کاری نمی‌کند، پس تغییرهای بعدی شما را برنمی‌گرداند. اگر چند کارت دارید، همه را همان‌جا اضافه کنید. مشتری از بین کارت‌هایی که گوشی‌شان وصل است یکی را انتخاب می‌کند.

بعد [برنامه را نصب کنید](#app)، روی گوشی‌ای که پیامک بانک به آن می‌آید، و [آن را وصل کنید](#connect). تا آن موقع این درگاه پرداختی نمی‌گیرد.

<a name="account"></a>

### شماره حساب و شبا

بعضی مشتری‌ها ترجیح می‌دهند به حساب واریز کنند. هر کارت می‌تواند این دو را هم داشته باشد:

</div>

```go
cardtocard.Card{Number: "6037991234567893", Holder: "سارا احمدی", Account: "0101234567001", Sheba: "IR110620000000123456789012"}
```

```rust
Card {
    number: "6037991234567893".into(),
    holder: "سارا احمدی".into(),
    account: "0101234567001".into(),
    sheba: "IR110620000000123456789012".into(),
    ..Default::default()
}
```

```php
CardToCard::addCard('6037991234567893', 'سارا احمدی', account: '0101234567001', sheba: 'IR110620000000123456789012');
```

<div dir="rtl">

صفحه‌ی پرداخت آن‌ها را زیر کارت، با دکمه‌ی کپی نشان می‌دهد. پول به همان حساب می‌آید، پس همان پیامک تأییدش می‌کند. ولی انتقال با شبا گاهی چند ساعت طول می‌کشد. واریزی که بعد از ۱۵ دقیقه برسد در برنامه می‌ماند تا سفارشش را دستی تأیید کنید.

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

مدیر فروشگاه می‌تواند در پنل خودتان کارت اضافه کند و گوشی وصل کند. یا پکیج را در کد خود صدا بزنید، یا API آن را اضافه کنید و فقط صفحه را بنویسید.

</div>

```go
card, err := cardtocard.AddCard(r, cardtocard.Card{Number: "6104331234567890", Holder: "سارا احمدی", Bank: "بانک ملت"})

cards, err := cardtocard.Cards(r)
changed, err := cardtocard.ChangeCard(r, cardtocard.Card{ID: card.ID, Holder: "سارا احمدی", Bank: "بانک ملت"})
removed, err := cardtocard.RemoveCard(r, card.ID)

phones, err := cardtocard.Phones(r)
link, err := cardtocard.Pair(r, "گوشی فروشگاه") // لینک و کد QR
cut, err := cardtocard.Revoke(r, phones[0].ID)
```

```rust
use laravel_card_to_card::{Card, add_card, cards, change_card, pair, phones, remove_card, revoke};

let card = add_card(Card {
    number: "6104331234567890".into(),
    holder: "سارا احمدی".into(),
    bank: "بانک ملت".into(),
    ..Default::default()
})
.await??;

let list = cards().await?;
let changed = change_card(Card { bank: "ملت".into(), ..card.clone() }).await??;
let removed = remove_card(&card.id).await?;

let connected = phones().await?;
let link = pair("گوشی فروشگاه").await?; // لینک و کد QR
let cut = revoke(connected[0].id).await?;
```

```php
use Negahi\CardToCard\Facades\CardToCard;

$card = CardToCard::addCard('6104331234567890', 'سارا احمدی', 'بانک ملت');

CardToCard::cards();
CardToCard::changeCard($card->id, 'سارا احمدی', 'بانک ملت');
CardToCard::removeCard($card->id);

CardToCard::phones();
CardToCard::pair('گوشی فروشگاه'); // لینک و کد QR
CardToCard::revoke(CardToCard::phones()[0]->id);
```

<div dir="rtl">

کارت تازه خودش در برنامه‌ی گوشی پیدا می‌شود و برنامه پیامک بانکش را می‌خواهد. مشتری‌ها کارت را بعد از آن می‌بینند. کارتی که برداشته شود پرداخت تازه‌ای نمی‌گیرد، ولی واریزی که در راه بوده باز هم تأیید می‌شود. شماره‌ی کارت عوض نمی‌شود. برای شماره‌ی دیگر، کارت تازه اضافه کنید.

کارت‌ها یک دقیقه کش می‌شوند و هر کدام از این تابع‌ها کش را پاک می‌کند. پس خودتان مستقیم در جدول چیزی ننویسید.

شماره کارت یا شبای اشتباه پذیرفته نمی‌شود و خطا می‌گوید کدام فیلد اشتباه است: `*CardError` در Go، `CardError` در Rust و استثنای `WrongCard` در PHP.

<a name="api"></a>

### API

یک خط این API را اضافه می‌کند. آن را پشت دسترسی مدیر بگذارید که اینجا `ManageShop` است:

</div>

```go
// routes/web.go
cardtocard.Routes(route.Prefix("/admin/card-to-card").Middleware(auth.Authenticate{}, middleware.ManageShop{}))
```

```rust
// src/routes/web.rs
route
    .prefix("/admin/card-to-card")
    .middleware(Authenticate)
    .middleware(ManageShop)
    .group(laravel_card_to_card::routes);
```

```php
// routes/web.php
use Negahi\CardToCard\Facades\CardToCard;

Route::prefix('admin/card-to-card')->middleware(['auth', 'can:manage-shop'])->group(fn () => CardToCard::routes());
```

<div dir="rtl">

**هر کس به این API دسترسی داشته باشد تعیین می‌کند پول مشتری‌ها کجا برود و می‌تواند پرداخت‌ها را تأیید کند.** اگر مشتری‌ها هم در سایت حساب دارند، ورود به حساب به‌تنهایی کافی نیست.

| درخواست | کارش |
| --- | --- |
| `GET /cards` | فهرست `cards`، به شکلی که پایین آمده |
| `POST /cards` | کارتی با `number`، `holder`، `bank`، `account` و `sheba` اضافه می‌کند و همان را برمی‌گرداند. فقط دو تای اول لازم هستند |
| `PUT /cards/1` | همه‌ی این‌ها جز شماره را از نو می‌نویسد و `done` برمی‌گرداند |
| `DELETE /cards/1` | کارت را از پرداخت‌های تازه برمی‌دارد و `done` برمی‌گرداند |
| `GET /phones` | فهرست `phones`، هر کدام با `id`، `name`، `cards`، `last_seen_at` و `online` |
| `POST /phones` | برای گوشی‌ای با این `name` لینک می‌سازد: `phone`، `qr`، `url`، `address`، `code` و `expires_at` |
| `GET /phones/1` | با `connected` می‌گوید گوشی وصل شده است یا نه |
| `DELETE /phones/1` | گوشی را قطع می‌کند و `done` برمی‌گرداند |

هر کارت به این شکل است:

</div>

```json
{
  "id": "1",
  "number": "6037991234567893",
  "holder": "سارا احمدی",
  "bank": "بانک ملی",
  "account": "",
  "sheba": "",
  "phone": "online"
}
```

<div dir="rtl">

مقدار `phone` وقتی مشتری‌ها کارت را می‌بینند `online` است، وقتی گوشی‌اش مدتی خبری نداده `away`، و تا وقتی پیامک بانکش در برنامه انتخاب نشده `none`. برای کارت اشتباه، جواب 422 است با `message`، `field` و `taken`. اگر کارت دیگری همین شماره را داشته باشد `taken` برابر true است. در مسیرهای وب، توکن CSRF را هم در هدر `X-CSRF-TOKEN` بفرستید.

<a name="samples"></a>

### صفحه‌های نمونه

دو صفحه که با همین API کار می‌کنند در [examples/admin](https://github.com/spirket/laravel-card-to-card/tree/main/examples/admin) هستند، به فارسی و بدون هیچ کتابخانه‌ای. آن‌ها را در مرورگر باز کنید تا ببینید چطور کار می‌کنند، بعد کپی کنید یا فقط ایده بگیرید.

<p><img src="docs/images/cards-page.webp" alt="صفحه‌ی نمونه‌ی کارت‌ها، با فهرست و فرم کارت تازه" width="560"></p>

<p><img src="docs/images/connect-page.webp" alt="صفحه‌ی نمونه‌ی اتصال با کد QR، آدرس و کد" width="560"></p>

<a name="own-page"></a>

### لینک اتصال گوشی

هر بخش از لینک اتصال را که خواستید نشان دهید:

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
$link = CardToCard::pair('گوشی فروشگاه');

$link->qr();   // کد QR به شکل SVG
$link->url();  // لینکی که برنامه را روی همان گوشی باز می‌کند
$link->code;   // برای نوشتن در برنامه، همراه $link->address

return response()->json($link)->header('Cache-Control', 'no-store'); // همه‌ی این‌ها و expires_at
```

<div dir="rtl">

لینک یک بار و تا ۱۰ دقیقه کار می‌کند. تابع `Connected` در Go، `connected` در Rust و `CardToCard::connected($link->phone)` در PHP می‌گویند که گوشی وصل شده است یا نه.

<a name="look"></a>

### تغییر ظاهر

نسخه‌ی خودتان از صفحه‌ی پرداخت را در `resources/views/vendor/card-to-card` بگذارید تا به جای صفحه‌ی پکیج بیاید.

- **Go:** دستور `laravel vendor:publish card-to-card pay` فایل `pay.html` را کپی می‌کند.
- **Rust:** فایل `pay.html` را از [صفحه‌های کریت](https://github.com/spirket/laravel-card-to-card/tree/main/rust/views) کپی کنید.
- **PHP:** دستور `php artisan vendor:publish --tag=card-to-card-views` فایل `pay.blade.php` را کپی می‌کند.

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
| `CARD_TO_CARD_PATH` | `card-to-card` | آدرس صفحه‌ی پرداخت در سایت شما |

کارت‌ها اینجا نیستند، چون [در دیتابیس شما](#cards) هستند. الگوی پیامک‌های غیرمعمول در کد تنظیم می‌شود: `SMSPatterns` در Go، و `sms_patterns` در Rust و در `config/card-to-card.php`. این فایل را در PHP دستور `php artisan vendor:publish --tag=card-to-card-config` می‌سازد. در Go و Rust تنظیمات را این‌طور تغییر دهید:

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
- گوشی گم‌شده را با دستور `card-to-card:phones --revoke=1` یا در پنل مدیریت قطع کنید.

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
