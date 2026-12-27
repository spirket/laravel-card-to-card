<div dir="rtl">

# کارت به کارت برای لاراول

پرداخت کارت به کارت که خودش تأیید می‌شود، برای فروشگاهی که درگاه ندارد. برای Laravel Go، Laravel Rust و لاراول PHP. برنامه‌ای روی گوشی اندروید فروشنده پیامک واریز بانک را می‌خواند و به سایت خبر می‌دهد. پول مستقیم به حساب فروشنده می‌رود و سرور واسطی در کار نیست.

- [دانلود برنامه](https://github.com/spirket/laravel-card-to-card/releases/download/app/card-to-card.apk)
- [راهنمای کامل](https://spirket.github.io/laravel-card-to-card/fa/)
- [English](README.md)

اگر برنامه پیامکی را اشتباه خواند، آن را با عددهای عوض‌شده در [گیت‌هاب](https://github.com/spirket/laravel-card-to-card/issues) بفرستید.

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
```

<div dir="rtl">

در Go و Rust، درگاه و پکیج آن را در برنامه‌ی خود بنویسید:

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
    providers.add(CardToCardServiceProvider::new());
})
```

<div dir="rtl">

پکیج به‌خودی‌خود چیزی به برنامه‌ی شما اضافه نمی‌کند: نه جدولی، نه مسیری و نه صفحه‌ای. در دو قدم بعدی خودتان انتخاب می‌کنید چه می‌خواهید.

با Laravel Go نسخه‌ی 0.5 به بالا، Laravel Rust نسخه‌ی 0.6 به بالا، و لاراول ۱۰ تا ۱۳ با PHP 8.1 به بالا کار می‌کند.

<a name="tables"></a>

### جدول‌ها

migrationها را در برنامه‌ی خود کپی کنید، نگاهشان کنید و همراه migrationهای خودتان اجرا کنید:

</div>

```shell go rust
laravel card-to-card:publish migrations
laravel migrate
```

```shell php
php artisan vendor:publish --tag=card-to-card-migrations
php artisan migrate
```

<div dir="rtl">

فایل‌ها به `database/migrations` می‌روند و فایلی که از قبل باشد عوض نمی‌شود. در Go، همین دستور خط‌هایی را نشان می‌دهد که باید به `All` در `database/migrations/migrations.go` اضافه کنید. برای اسم، schema یا اتصال دیگر، قبل از کپی کردن [تنظیماتش را عوض کنید](#columns).

در PHP سه برچسب برای `vendor:publish` هست: `card-to-card-migrations`، `card-to-card-views` برای [صفحه‌های نمونه](#samples) و `card-to-card-config` برای [تنظیمات](#settings).

<a name="routes"></a>

### مسیرها

مسیرهایی را اضافه کنید که برنامه‌ی گوشی و صفحه‌ی مشتری از آن‌ها می‌پرسند. این مسیرها session و توکن CSRF ندارند: برنامه درخواست‌هایش را امضا می‌کند و هر پرداخت با توکن بلندش شناخته می‌شود.

</div>

```go
// bootstrap/app.go
laravel.Options{
	Routes: laravel.Routes{
		Bare: func(route *routing.Router, _ *config.Config) {
			cardtocard.PhoneRoutes(route.Prefix("/card-to-card"))
			cardtocard.PaymentRoutes(route.Prefix("/card-to-card"))
		},
		Web: routes.Web,
	},
}
```

```rust
// src/app.rs
.with_routing(|routing, _| {
    routing.routes(|route| {
        route.prefix("/card-to-card").group(laravel_card_to_card::phone_routes);
        route.prefix("/card-to-card").group(laravel_card_to_card::payment_routes);
    });
    routing.web(routes::web);
})
```

```php
// routes/web.php
use Negahi\CardToCard\Facades\CardToCard;

Route::prefix('card-to-card')->group(function () {
    CardToCard::phoneRoutes();
    CardToCard::paymentRoutes();
});
```

<div dir="rtl">

گوشی‌ها به همین آدرس وصل می‌شوند، پس بعداً `card-to-card` را عوض نکنید. مسیرهای [پنل مدیریت](#api) از این‌ها جدا هستند.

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

JSON مشتری آن‌ها را همراه کارت دارد. پول به همان حساب می‌آید، پس همان پیامک تأییدش می‌کند. ولی انتقال با شبا گاهی چند ساعت طول می‌کشد. واریزی که بعد از ۱۵ دقیقه برسد منتظر می‌ماند تا سفارشش را دستی تأیید کنید.

<a name="app"></a>

## برنامه‌ی گوشی

برنامه آماده‌ی نصب است و به اندروید ۸ یا بالاتر نیاز دارد.

1. روی گوشی‌ای که پیامک بانک به آن می‌آید، [card-to-card.apk](https://github.com/spirket/laravel-card-to-card/releases/download/app/card-to-card.apk) را دانلود کنید.
2. فایل را باز کنید. اندروید یک بار می‌پرسد که مرورگر اجازه‌ی نصب برنامه دارد یا نه. اجازه بدهید.
3. برنامه را باز کنید و یک الگوی قفل بکشید. از آن به بعد برنامه با همین الگو، یا با اثر انگشت و چهره‌ی گوشی، باز می‌شود.

اگر گوشی اجازه‌ی خواندن پیامک را نداد، در تنظیمات اندروید صفحه‌ی همین برنامه را باز کنید، سه‌نقطه‌ی بالای صفحه را بزنید و «Allow restricted settings» یا «اجازه‌ی تنظیمات محدود» را انتخاب کنید. نسخه‌های جدید اندروید برای برنامه‌ای که از فروشگاه نیامده این را می‌خواهند.

برای به‌روزرسانی، فایل جدید را روی برنامه‌ی قبلی نصب کنید. فروشگاه‌ها در برنامه می‌مانند.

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

<a name="iphone"></a>

## اتصال آیفون

آیفون برنامه نمی‌خواهد. یک اتوماسیون در برنامه‌ی Shortcuts خود اپل هر پیامک بانک را به سایت شما می‌فرستد و سایت آن را می‌خواند. این آیفونِ فروشنده است و مشتری چیزی نصب نمی‌کند.

برای هر کارتی که پیامکش به آیفون می‌آید یک کلید بسازید. دستور، id کارت را می‌گیرد و پنل شما هم می‌تواند همین کار را بکند:

</div>

```shell go rust
laravel card-to-card:pair "Shop iPhone" --iphone=1
```

```shell php
php artisan card-to-card:pair "Shop iPhone" --iphone=1
```

```go
key, err := cardtocard.PairIPhone(r, card.ID, "Shop iPhone") // key.Address و key.Key
```

```rust
let key = pair_iphone(&card.id, "Shop iPhone").await?; // نشانی و کلید، یا None اگر چنین کارتی نباشد
```

```php
$key = CardToCard::pairIPhone($card->id, 'Shop iPhone'); // $key->address و $key->key، یا null اگر چنین کارتی نباشد
```

<div dir="rtl">

در API همین کار با `POST /iphones` و فیلدهای `card` و `name` انجام می‌شود و جوابش `phone`، `address`، `key` و `expires_at` است. صفحه‌ی نمونه‌ی گوشی‌ها هم مرحله‌ها را با دکمه‌ی کپی هر مقدار نشان می‌دهد.

<p><img src="docs/images/iphone-page.webp" alt="صفحه‌ی نمونه با مرحله‌های آیفون، نشانی و کلید" width="560"></p>

<a name="automation"></a>

### ساخت اتوماسیون

سایت باید HTTPS داشته باشد. این کار را برای هر کارت یک بار انجام دهید:

1. برنامه‌ی Shortcuts را باز کنید، به **Automation** بروید، **+** را بزنید و **Message** را انتخاب کنید.
2. در **Sender** فرستنده‌ی پیامک بانک را انتخاب کنید. بعد **Run Immediately** را انتخاب کنید. در iOS 27 گزینه‌ی **Confirm Before Run** را خاموش و **Automation** را روشن بگذارید.
3. کار **Get Contents of URL** را اضافه کنید و نشانی را در آن بنویسید.
4. جزئیات همین کار را باز کنید. **Method** را **POST** و **Request Body** را **JSON** کنید و سه فیلد از نوع **Text** بسازید:

| فیلد | مقدار |
| --- | --- |
| `key` | کلید |
| `text` | **Shortcut Input** و داخل آن **Content** |
| `sender` | **Shortcut Input** و داخل آن **Sender** |

5. یک بار با دکمه‌ی پخش اجرایش کنید. اگر آیفون پرسید که اجازه دارد به سایت شما وصل شود، **Always Allow** را بزنید. همین درخواست اول آیفون را وصل می‌کند و باید تا ۲۴ ساعت بعد برسد.

اگر وقتی آیفون قفل است چیزی نمی‌رسد، جزئیات اتوماسیون را باز کنید و در **Privacy** گزینه‌ی **Allow Running When Locked** را روشن کنید.

<a name="iphone-sms"></a>

### سایت با پیامک چه می‌کند

واریز درست مثل برنامه‌ی اندروید پیدا می‌شود، با همان رویدادها و همان تصمیم‌ها. سایت مبلغ، زمان، فرستنده و واریزکننده را نگه می‌دارد. متن پیامک هیچ‌وقت ذخیره نمی‌شود و پیامکی که رمز یک‌بارمصرف دارد کنار گذاشته می‌شود.

`last_sms` هر گوشی می‌گوید آخرین پیامش چه بوده:

| `last_sms` | یعنی |
| --- | --- |
| `test` | اتوماسیون بدون پیامک به سایت رسیده |
| `deposit`، `withdrawal` | پیامک خوانده شده |
| `another_account` | برای حساب دیگری از شما در همان بانک بوده |
| `unreadable` | شبیه واریز است، ولی مبلغش خوانده نشده. یک الگو به [`sms_patterns`](#settings) اضافه کنید |
| `other` | درباره‌ی پول حساب نبوده |

<a name="iphone-differences"></a>

### آیفون چه فرقی دارد

- **پیامک دوباره فرستاده نمی‌شود.** اگر همان لحظه آیفون آفلاین یا سایت از دسترس خارج باشد، واریز به سایت نمی‌رسد. پرداختش را در پنل خود، یا با صفحه‌ی `card-to-card.deposits` از [صفحه‌های نمونه](#samples)، دستی تأیید کنید.
- **آیفون همیشه آنلاین حساب می‌شود،** چون فقط وقتی پیامک می‌آید حرف می‌زند. `phone_timeout` درباره‌ی آن نیست. اگر آیفون را کنار گذاشتید، قطعش کنید.
- **موجودی جلوی پیامک جعلی را می‌گیرد.** واریزی که موجودی‌اش با پیامک قبلی نخواند منتظر شما می‌ماند، و واریزهای بعدی هم تا یکی از آن‌ها را تأیید کنید. اگر پیامکی هیچ‌وقت نرسیده باشد، یک تأیید دستی همه‌چیز را درست می‌کند.
- **شماره حساب کارت را بنویسید،** اگر در یک بانک چند حساب دارید. آن وقت پیامک حساب‌های دیگر کنار گذاشته می‌شود.
- **برای هر کارت یک گوشی.** اگر هم اندروید و هم آیفون برای یک کارت وصل باشند، هر واریز دو بار گزارش می‌شود و دومی بدون سفارش می‌ماند.

هر کس کلید را داشته باشد می‌تواند برای همان کارت واریز گزارش کند، ولی نمی‌تواند پرداختی را تأیید کند، سفارش‌ها را ببیند یا چیزی را تغییر دهد. سایت فقط هش کلید را نگه می‌دارد. پس اگر کلید گم شد، گوشی را با `card-to-card:phones --revoke=1` قطع کنید و کلید تازه بسازید.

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
    .group(laravel_card_to_card::routes::<User>); // کاربر برنامه‌ی شما، که id او با هر تصمیم می‌ماند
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
| `PUT /cards/1` | همه‌ی این‌ها جز شماره را از نو می‌نویسد و کارت را برمی‌گرداند |
| `DELETE /cards/1` | کارت را از پرداخت‌های تازه برمی‌دارد |
| `GET /phones` | فهرست `phones`، هر کدام با `id`، `name`، `cards`، `last_seen_at`، `online`، `iphone` و [`last_sms`](#iphone-sms) |
| `POST /phones` | برای گوشی‌ای با این `name` لینک می‌سازد: `phone`، `qr`، `url`، `address`، `code` و `expires_at` |
| `POST /iphones` | برای [آیفونی](#iphone) با این `name` که پیامک `card` به آن می‌آید کلید می‌سازد: `phone`، `address`، `key` و `expires_at` |
| `GET /phones/1` | با `connected` می‌گوید گوشی وصل شده است یا نه |
| `DELETE /phones/1` | گوشی را قطع می‌کند |
| `GET /payments` | فهرست `payments` که منتظر پول هستند، هر کدام با `payment` (همان id شما)، `gateway`، `amount`، `payable`، `cards`، `started_at`، `expires_at` و `claimed` |
| `POST /payments/A-7/confirm` | پرداختی را بدون پیامک تأیید می‌کند، مثلاً انتقال با شبا |
| `GET /deposits` | فهرست `deposits` که منتظر تصمیم هستند. با `?status=rejected` یا [وضعیت](#facts) دیگر، ۱۰۰ واریز آخر همان وضعیت |
| `POST /deposits/3/confirm` | پرداخت این واریز را تأیید می‌کند، یا پرداختی را که در `payment` آمده وقتی واریز سفارشی ندارد |
| `POST /deposits/3/reject` | واریز را رد می‌کند، و اگر بخواهید با `reason` |

تغییری که جوابی ندارد وضعیت 204 می‌دهد. چیزی که وجود ندارد 404 است، و واریز یا پرداختی که قبلاً درباره‌اش تصمیم گرفته شده 409.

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

چهار صفحه‌ی فارسی که فقط با همین API کار می‌کنند همراه پکیج هستند، بدون هیچ کتابخانه‌ای: صفحه‌ی پرداخت، و صفحه‌های مدیر برای کارت‌ها، گوشی‌ها و واریزها. یک دستور کپی‌شان می‌کند و بعد مال شما هستند:

</div>

```shell go rust
laravel card-to-card:publish views
```

```shell php
php artisan vendor:publish --tag=card-to-card-views
```

<div dir="rtl">

صفحه‌ها به `resources/views/vendor/card-to-card` می‌روند، در PHP به شکل Blade، و در Go به `resources/views/card-to-card`. همچنین اسکریپت، استایل و فونت‌ها به `public/vendor/card-to-card` می‌روند. خود پکیج از هیچ‌کدام استفاده نمی‌کند. پس برای هر کدام که می‌خواهید یک مسیر بنویسید و صفحه‌های مدیر را پشت همان دسترسی API بگذارید:

</div>

```go
// routes/web.go
route.View("/pay/{token}", "card-to-card.pay", nil)
route.Middleware(auth.Authenticate{}, middleware.ManageShop{}).View("/admin/deposits", "card-to-card.deposits", nil)
```

```rust
// src/routes/web.rs
route.view("/pay/{token}", "vendor.card-to-card.pay");
route
    .middleware(Authenticate)
    .middleware(ManageShop)
    .group(|route| {
        route.view("/admin/deposits", "vendor.card-to-card.deposits");
    });
```

```php
// routes/web.php
Route::view('pay/{token}', 'vendor.card-to-card.pay');
Route::view('admin/deposits', 'vendor.card-to-card.deposits')->middleware(['auth', 'can:manage-shop']);
```

<div dir="rtl">

اگر به مسیرها آدرس دیگری داده‌اید، `base` را در خط‌های اول `pay.js` و `api.js` عوض کنید.

<p><img src="docs/images/deposits-page.webp" alt="صفحه‌ی نمونه‌ی واریزهای منتظر تصمیم، با اسم واریزکننده" width="560"></p>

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

<a name="page"></a>

### صفحه‌ی مشتری

صفحه مال خودتان است، با طراحی خودتان. یک آدرس همه‌ی چیزی را که نشان می‌دهید می‌دهد، با توکن پرداخت که همان `Token` پرداختی است که شروع کردید:

</div>

```http
GET /card-to-card/payments/{token}
```

```json
{
  "token": "kY3v…",
  "status": "pending",
  "amount": 2500000,
  "payable": 2501370,
  "cards": [
    { "id": "1", "number": "6037991234567893", "holder": "سارا احمدی", "bank": "بانک ملی", "account": "", "sheba": "" }
  ],
  "started_at": 1798372800,
  "expires_at": 1798373400,
  "seconds_left": 480,
  "claimed": false,
  "back_url": "https://shop.example/callback?card-to-card=kY3v…",
  "shop": "فروشگاه گلدان",
  "logo": ""
}
```

<div dir="rtl">

مبلغ‌ها به ریال هستند و مشتری باید دقیقاً `payable` را واریز کند. زمان‌ها ثانیه‌ی یونیکس هستند. هر چند ثانیه دوباره بپرسید و بر اساس `status` عمل کنید:

| `status` | معنی‌اش |
| --- | --- |
| `pending` | مشتری هنوز وقت دارد |
| `review` | پول آمده و منتظر تصمیم فروشگاه است |
| `paid` | تأیید شده است. مشتری را به `back_url` بفرستید تا آنجا پرداخت را verify کنید |
| `expired` | مهلت تمام شده است. واریزی که دیر برسد باز هم می‌تواند آن را پرداخت کند |

درخواست `POST /card-to-card/payments/{token}/claim` یعنی مشتری می‌گوید واریز کرده است، و پرداخت بالای فهرست فروشگاه می‌آید. در کد خودتان همین‌ها `Payment` و `Claim` در Go، `payment` و `claim` در Rust، و `CardToCard::payment()` و `CardToCard::claim()` در PHP هستند.

در SPA همین را در همان صفحه نشان دهید، با توکنی که از API خودتان می‌آید. برای صفحه‌ای با آدرس جدا، مثل [صفحه‌ی نمونه](#samples)، در [تنظیمات](#settings) مقدار `pay_url` را `https://shop.example/pay/{token}` بگذارید. پرداخت مثل هر درگاه دیگر به آنجا می‌رود.

<p><img src="docs/images/pay-page.webp" alt="صفحه‌ی پرداخت نمونه با مبلغ و دو کارت" width="280"></p>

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

رویداد `DepositNeedsReview` خبر می‌دهد که واریزی منتظر تصمیم یک نفر است. این رویدادها در همان درخواستی اجرا می‌شوند که واریز را آورده، پس کارهای طولانی را به صف بفرستید.

<a name="decide"></a>

## تأیید در برنامه‌ی شما

به‌طور پیش‌فرض، واریزی که دقیقاً مبلغ یک پرداخت را دارد با خبر گوشی تأیید می‌شود. اگر تصمیم باید در پنل خودتان و با دسترسی‌های خودتان گرفته شود، در [تنظیمات](#settings) مقدار `confirm` را `application` بگذارید:

</div>

```go
cards := cardtocard.New(func(config *cardtocard.Config) {
	config.Confirm = cardtocard.ByApplication
})
```

```rust
config.section_mut::<CardToCardConfig>().confirm = ConfirmedBy::Application;
```

```php
// config/card-to-card.php
'confirm' => 'application',
```

<div dir="rtl">

از آن به بعد برنامه‌ی گوشی فقط خبر می‌دهد. دکمه‌ی تأیید ندارد و سایت تأیید گوشی را نمی‌پذیرد. تا برنامه‌ی شما تصمیم نگیرد چیزی پرداخت‌شده نیست:

1. واریزی می‌آید که مبلغ یک پرداخت را دارد و پکیج رویداد `DepositMatched` را می‌فرستد. صفحه‌ی مشتری `review` را نشان می‌دهد.
2. برنامه‌ی شما به کسی که اجازه‌ی تصمیم دارد خبر می‌دهد.
3. او تأیید یا رد می‌کند. وقتی تأیید شود، پکیج `PaymentConfirmed` را می‌فرستد.

</div>

```go
// listeners/tell_accountant.go
func TellAccountant(ctx context.Context, event cardtocard.DepositMatched) error {
	// event.Deposit حرف پیامک است و event.PaymentID همان id شماست.
	return notification.Send(ctx, accountant, DepositCame{ID: event.Deposit.ID, Payment: event.PaymentID})
}

// در پنل شما، پشت دسترسی خودتان:
done, err := cardtocard.Confirm(r, id, cardtocard.Decision{By: user.Email})
done, err := cardtocard.Reject(r, id, cardtocard.Decision{By: user.Email, Reason: "در صورت‌حساب بانک نبود"})
```

```rust
// src/listeners/tell_accountant.rs
#[listener]
pub async fn tell_accountant(event: Event<DepositMatched>) -> laravel::Result<()> {
    // event.deposit حرف پیامک است و event.payment_id همان id شماست.
    accountant().await?.notify(DepositCame::new(&event.deposit, &event.payment_id)).await
}

// در پنل شما، پشت دسترسی خودتان:
let done = confirm(id, Decision { by: Some(user.email.clone()), ..Default::default() }).await?;
let done = reject(id, Decision { by: Some(user.email.clone()), reason: Some("در صورت‌حساب بانک نبود".into()), ..Default::default() }).await?;
```

```php
use Negahi\CardToCard\Events\DepositMatched;
use Negahi\CardToCard\Facades\CardToCard;

Event::listen(function (DepositMatched $event) {
    // $event->deposit حرف پیامک است و $event->paymentId همان id شماست.
    $accountant->notify(new DepositCame($event->deposit, $event->paymentId));
});

// در پنل شما، پشت دسترسی خودتان:
$done = CardToCard::confirm($id, by: $user->email);
$done = CardToCard::reject($id, by: $user->email, reason: 'در صورت‌حساب بانک نبود');
```

<div dir="rtl">

اگر قبلاً کسی تصمیم گرفته باشد، جواب false است. [API](#api) و صفحه‌ی نمونه‌ی واریزها هم همین کار را می‌کنند، با id کاربری که وارد شده است.

واریزی که مبلغش با هیچ پرداختی نمی‌خواند `DepositNeedsReview` را می‌فرستد. آن را با id پرداختش تأیید کنید: `PaymentID` در Go، `payment_id` در Rust و ورودی دوم در PHP. پرداختی که هیچ پیامکی ندارد، مثل انتقال با شبا، با `ConfirmPayment`، `confirm_payment` یا `CardToCard::confirmPayment()` تأیید می‌شود.

در این حالت `review_above`، `check_balance` و کلید داخل برنامه‌ی گوشی اثری ندارند، چون برنامه‌ی شما درباره‌ی هر واریز تصمیم می‌گیرد.

<a name="facts"></a>

### اطلاعات هر واریز

هر رویداد همه‌ی اطلاعات واریز را دارد، و API و تابع‌ها هم همین‌طور. چیزی که پیامک بانک نمی‌گوید `null` است، و هیچ‌وقت حذف یا حدس زده نمی‌شود:

</div>

```json
{
  "id": 3,
  "status": "review",
  "card": "1",
  "sender": "+985000",
  "amount": 2501370,
  "received_at": 1798372950,
  "payer_card": "4821",
  "payer_name": null,
  "balance_follows": true,
  "payment": "A-7",
  "decided_by": null,
  "decided_at": null,
  "reason": null
}
```

<div dir="rtl">

| فیلد | چیست |
| --- | --- |
| `amount` | مبلغ دقیقی که آمده، به ریال |
| `received_at` | زمان پیامک، به ثانیه‌ی یونیکس |
| `payer_card` | چهار رقم آخر کارت واریزکننده |
| `payer_name` | اسم واریزکننده |
| `balance_follows` | موجودی با پیامک قبلی می‌خواند یا نه. `false` شاید پیامک جعلی باشد و `null` یعنی نمی‌شود فهمید |
| `payment` | همان id شما برای پرداختی که این مبلغ را دارد، یا با این واریز پرداخت شده |
| `status` | وقتی منتظر است `review` یا `unmatched`، با پرداخت یا بدون آن. `matched` پرداخت را کامل کرده، و `rejected` و `dismissed` برای هیچ پرداختی نبوده‌اند. `held` برای کارتی است که [چند فروشگاه](#connect) دارند |

`payer_card` و `payer_name` به آخرین نسخه‌ی برنامه‌ی گوشی نیاز دارند.

<a name="audit"></a>

### ثبت تصمیم‌ها

هر تصمیم در دیتابیس شما می‌ماند: `decided_by`، `decided_at` و `reason` در واریز، و `decided_by` در پرداخت. تصمیمی که در برنامه‌ی گوشی گرفته شود گوشی را دارد، مثل `phone:3`. اگر گزارش خودتان را دارید، `PaymentConfirmed` هم `by`، `byHand` و واریز را دارد، که اگر پیامکی در کار نبوده `null` است.

<a name="match"></a>

## تشخیص واریز

به مبلغ هر سفارش ۱ تا ۹۹۹ تومان اضافه می‌شود و هیچ‌وقت چیزی کم نمی‌شود. تا ۱۵ دقیقه هیچ پرداخت دیگری همان مبلغ را نمی‌گیرد. پس خود مبلغ نشان می‌دهد واریز برای کیست.

| اتفاق | کاری که پکیج می‌کند |
| --- | --- |
| مشتری مبلغ دقیق را واریز می‌کند | پرداخت خودش تأیید می‌شود، یا اگر خواسته باشید منتظر [برنامه‌ی شما](#decide) می‌ماند |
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
- **فروشگاهی که در پنل خودش تأیید می‌کند** اینجا دکمه‌ی تأیید ندارد. گوشی فقط واریزهایش را خبر می‌دهد.
- **سلامت** هر فروشگاه نشان می‌دهد چه چیزی جلوی تأیید خودکار را گرفته، با دکمه‌ای برای درست کردنش.

<a name="settings"></a>

## تنظیمات

تنظیمات را برنامه‌ی شما می‌دهد، مثلاً از جدولی که مدیر ویرایش می‌کند. هیچ چیزی از `.env` خوانده نمی‌شود. پکیج در هر عملیات تابع شما را صدا می‌زند و چیزی از آن را نگه نمی‌دارد، پس هر تغییری همان لحظه اثر دارد، در Octane و queue workerها هم:

</div>

```go
// bootstrap/app.go
cards := cardtocard.New().SettingsUsing(func(ctx context.Context, config *cardtocard.Config) error {
	shop, err := model.First[models.ShopSettings](ctx)
	if err != nil {
		return err
	}
	config.PayFor = time.Duration(shop.Minutes) * time.Minute
	config.Confirm = cardtocard.ConfirmedBy(shop.Confirm)

	return nil
})
```

```rust
// src/app.rs
providers.add(CardToCardServiceProvider::new().settings_using(|mut config| async move {
    let shop = ShopSettings::query().first_or_fail().await?;
    config.pay_for = Duration::from_secs(60 * shop.minutes).into();
    config.review_above = Some(Money::toman(shop.review_above));

    Ok(config)
}));
```

```php
// app/Providers/AppServiceProvider.php
use Negahi\CardToCard\Facades\CardToCard;

public function boot(): void
{
    CardToCard::settingsUsing(fn () => [
        'minutes' => ShopSettings::current()->minutes,
        'confirm' => ShopSettings::current()->confirm,
    ]);
}
```

<div dir="rtl">

هر چه این تابع ندهد از تنظیمات ثابت می‌آید. در PHP این‌ها در `config/card-to-card.php` هستند که دستور `php artisan vendor:publish --tag=card-to-card-config` می‌سازد، و مقدار خالی یعنی داده نشده است. در Go و Rust در کد هستند:

</div>

```go
// bootstrap/app.go
cards := cardtocard.New(func(config *cardtocard.Config) {
	config.PayURL = "https://shop.example/pay/{token}"
	config.SMSPatterns = []string{`variz (?<amount>\d+) (?<unit>rial|toman)`}
})
```

```rust
// src/app.rs
.with_config(|config, _env| {
    let cards = config.section_mut::<CardToCardConfig>();
    cards.pay_url = "https://shop.example/pay/{token}".into();
    cards.sms_patterns = vec![r"variz (?<amount>\d+) (?<unit>rial|toman)".into()];
})
```

<div dir="rtl">

اسم‌ها در Rust همان اسم‌های PHP هستند، جز `pay_for` و `reserve_for`.

| PHP | Go | مقدار پیش‌فرض | کارش |
| --- | --- | --- | --- |
| `shop` | `Shop` | اسم برنامه‌ی لاراول | اسم فروشگاه در JSON مشتری و برنامه‌ی گوشی |
| `logo` | `Logo` | ندارد | آدرس یک لوگوی مربع |
| `pay_url` | `PayURL` | ندارد | صفحه‌ای که مشتری در آن پرداخت می‌کند، با `{token}` |
| `confirm` | `Confirm` | `phone` | چه کسی واریز را تأیید می‌کند: `phone` یا [`application`](#decide) |
| `minutes` | `PayFor` | ۱۰ دقیقه | مهلت پرداخت مشتری |
| `reserve_minutes` | `ReserveFor` | ۱۵ دقیقه | تا کی پرداخت دیگری همان مبلغ را نمی‌گیرد |
| `max_extra` | `MaxExtra` | 999 | بیشترین مبلغی که به سفارش اضافه می‌شود، به تومان |
| `review_above` | `ReviewAbove` | ندارد | پرداخت از این مبلغ به بالا همیشه منتظر شما می‌ماند. در PHP به تومان است |
| `check_balance` | `CheckBalance` | `true` | واریزی که موجودی‌اش با پیامک قبلی نمی‌خواند منتظر بماند یا نه |
| `phone_timeout` | `PhoneTimeout` | ۶۰ دقیقه | بعد از چه مدت بی‌خبری از گوشی، درگاه پرداخت تازه نمی‌گیرد |
| `sms_patterns` | `SMSPatterns` | ندارد | عبارت‌های منظم برای پیامک‌های غیرمعمول، با گروه‌های `amount`، `balance`، `account`، `unit`، `payerCard` و `payerName`. فقط اولی لازم است |
| `connection` | `Connection` | پیش‌فرض برنامه | اتصال دیتابیس جدول‌ها |
| `tables` | `Tables` | پایین | اسم جدول‌ها |

دو تای آخر فقط در تنظیمات ثابت هستند، چون migrationها هم به آن‌ها نیاز دارند. کارت‌ها اینجا نیستند، چون [در دیتابیس شما](#cards) هستند.

<a name="columns"></a>

### اسم و ساختار جدول‌ها

اسم‌ها را قبل از کپی کردن migrationها عوض کنید. در PostgreSQL اسم می‌تواند schema هم داشته باشد، که باید از قبل ساخته شده باشد:

</div>

```go
cards := cardtocard.New(func(config *cardtocard.Config) {
	config.Tables.Payments = "payments.card_payments"
	config.Tables.Deposits = "payments.card_deposits"
})
```

```rust
let cards = config.section_mut::<CardToCardConfig>();
cards.tables.payments = "payments.card_payments".into();
cards.tables.deposits = "payments.card_deposits".into();
```

```php
// config/card-to-card.php
'tables' => [
    'payments' => 'payments.card_payments',
    'deposits' => 'payments.card_deposits',
    'cards' => 'card_to_card_cards',
    'devices' => 'card_to_card_devices',
    'amounts' => 'card_to_card_amounts',
    'options' => 'card_to_card_options',
],
```

<div dir="rtl">

در PHP، migrationها همین اسم‌ها را موقع اجرا می‌خوانند. در Go و Rust، دستور کپی آن‌ها را در فایل‌ها می‌نویسد.

جدول‌ها در هر سه زبان یکی هستند. مبلغ‌ها به ریال هستند و زمان‌هایی که به `_at` ختم می‌شوند ثانیه‌ی یونیکس، جز `created_at` و `updated_at`.

| جدول | ستون‌ها |
| --- | --- |
| `card_to_card_payments` | `id`، `token`، `payment_id` (همان id شما)، `gateway`، `card`، `cards`، `amount`، `payable`، `callback_url`، `status`، `started_at`، `expires_at`، `reserved_until`، `claimed_at`، `paid_at`، `decided_by`، `created_at`، `updated_at` |
| `card_to_card_deposits` | `id`، `device_id`، `sms_id`، `card`، `sender`، `amount`، `balance_follows`، `payer_card`، `payer_name`، `status`، `card_to_card_payment_id`، `received_at`، `decided_by`، `decided_at`، `reason`، `created_at`، `updated_at` |
| `card_to_card_cards` | `id`، `number`، `holder`، `bank`، `account`، `sheba`، `removed_at`، `created_at`، `updated_at` |
| `card_to_card_devices` | گوشی‌ها: `id`، `name`، `code_hash`، `code_expires_at`، `public_key`، `key_hash`، `heard`، `cards`، `last_seen_at`، `revoked_at`، `created_at`، `updated_at` |
| `card_to_card_amounts` | `id`، `card`، `payable`، `reserved_until`. اندیس یکتای آن نمی‌گذارد دو پرداخت یک مبلغ داشته باشند |
| `card_to_card_options` | `name`، `value`: چیزی که فروشنده در برنامه‌ی گوشی عوض می‌کند |

می‌توانید در migrationهای خودتان ستون و اندیس اضافه کنید. این ستون‌ها و اندیس‌های یکتا را نگه دارید، چون پکیج به آن‌ها نیاز دارد.

<a name="safety"></a>

## امنیت

- کلید امضای هر گوشی از آن بیرون نمی‌آید. سایت فقط کلید عمومی را دارد.
- از پیامک واریز فقط مبلغ، زمان، فرستنده و درست بودن موجودی به سایت شما می‌رود، و اگر پیامک بگوید چهار رقم آخر کارت و اسم واریزکننده. پیامک‌های دیگر از گوشی اندروید بیرون نمی‌روند. [آیفون](#iphone) پیامک‌های بانکی را که انتخاب کرده‌اید می‌فرستد و سایت متنشان را نگه نمی‌دارد.
- برنامه با الگو، یا اثر انگشت و چهره‌ی گوشی، باز می‌شود و یک دقیقه بعد از خروج قفل می‌شود. این قفل فقط برنامه را می‌بندد. پیامک‌های بانک در برنامه‌ی پیامک گوشی هم هستند، پس خود گوشی را هم قفل کنید.
- شماره‌ی فرستنده‌ی پیامک را می‌شود جعل کرد. برای همین اگر موجودی پیامک با پیامک قبلی نخواند، پرداخت منتظر فروشنده می‌ماند. برای اینکه مبلغ‌های زیاد همیشه دستی تأیید شوند، `review_above` را تنظیم کنید، یا [در برنامه‌ی خودتان تأیید کنید](#decide).
- گوشی گم‌شده را با دستور `card-to-card:phones --revoke=1` یا در پنل مدیریت قطع کنید.

<a name="notes"></a>

## خوب است بدانید

- برنامه برای اندروید است و [آیفون](#iphone) بدون برنامه کار می‌کند. قدم‌های بعدی عکس رسید مشتری، فهرست پرداخت‌ها با فیلتر و گزارش ماهانه هستند.
- هر سه زبان جدول‌ها، API و صفحه‌های نمونه‌ی یکسانی دارند و برنامه‌ی گوشی با هر سه کار می‌کند.
- پکیج متن‌باز است. برنامه‌ی گوشی رایگان است و کد آن عمومی نیست.
- برای کار روی خود پکیج، [CONTRIBUTING.md](https://github.com/spirket/laravel-card-to-card/blob/main/CONTRIBUTING.md) را بخوانید.

## مجوز

[MIT](LICENSE)

</div>
