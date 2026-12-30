<div dir="rtl">

# تأیید خودکار پرداخت کارت‌به‌کارت در لاراول | Laravel Card to Card

پکیج Laravel Card to Card واریزی‌های کارت‌به‌کارت را با سفارش‌های فروشگاه تطبیق می‌دهد و پرداخت را خودکار تأیید می‌کند. پیامک واریز بانک به گوشی خود فروشنده می‌آید و گوشی واریز را به سایت گزارش می‌کند. این کار در اندروید با یک برنامه و در آیفون با یک اتوماسیون انجام می‌شود. پول مستقیم به حساب فروشنده می‌رود و سرور واسطی وجود ندارد.

این پکیج با لاراول PHP، ‎Laravel Go‎ و ‎Laravel Rust‎ کار می‌کند. این پکیج یک درگاه برای [laravel-pardakht](https://github.com/spirket/laravel-pardakht) است، بنابراین کد پرداخت شما با درگاه‌های دیگر فرقی ندارد.

- [مستندات کامل](https://spirket.github.io/laravel-card-to-card/fa/)
- [English](README.md)
- [دانلود برنامه‌ی اندروید](https://github.com/spirket/laravel-card-to-card/releases/download/app/card-to-card.apk)

اگر برنامه پیامکی را اشتباه خواند، متن آن را [در یک issue](https://github.com/spirket/laravel-card-to-card/issues) بفرستید. پیش از ارسال، عددهای آن را تغییر دهید.

<a name="install-fa"></a>

## نصب

این پکیج با لاراول ۱۰ تا ۱۳ روی PHP 8.1 یا جدیدتر، ‎Laravel Go‎ نسخه‌ی 0.5 یا جدیدتر و ‎Laravel Rust‎ نسخه‌ی 0.6 یا جدیدتر کار می‌کند. آن را با ابزار زبان خود نصب کنید:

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

در Go و Rust، درگاه و پکیج را در برنامه ثبت کنید. در PHP، لاراول پکیج را خودش پیدا می‌کند و کار دیگری لازم نیست:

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

پکیج به‌خودی‌خود جدول، مسیر یا صفحه‌ای اضافه نمی‌کند. هر کدام را که لازم دارید در مرحله‌های بعد اضافه کنید.

<a name="tables-fa"></a>

### انتشار مایگریشن‌ها

مایگریشن‌ها را در برنامه‌ی خود کپی کنید، آن‌ها را مرور کنید و اجرا کنید:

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

فایل‌ها در `database/migrations` قرار می‌گیرند و فایلی که از قبل وجود داشته باشد تغییر نمی‌کند. در Go، خط‌هایی را که دستور چاپ می‌کند به `All` در `database/migrations/migrations.go` اضافه کنید. برای استفاده از نام جدول، schema یا اتصال دیگر، پیش از کپی کردن فایل‌ها [تنظیمات آن را تغییر دهید](#columns-fa).

در PHP، دستور `vendor:publish` سه برچسب دارد:

- `card-to-card-migrations` برای مایگریشن‌ها.
- `card-to-card-views` برای [صفحه‌های نمونه](#samples-fa).
- `card-to-card-config` برای [تنظیمات](#settings-fa).

<a name="routes-fa"></a>

### اضافه کردن مسیرها

گوشی و صفحه‌ی مشتری درخواست‌های خود را به این مسیرها می‌فرستند. این مسیرها به session و توکن CSRF نیاز ندارند. برنامه درخواست‌هایش را امضا می‌کند و هر پرداخت با توکن بلند خود شناخته می‌شود:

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

> [!WARNING]
> گوشی‌ها به همین آدرس متصل می‌شوند. اگر `card-to-card` را بعداً تغییر دهید، گوشی‌های متصل از کار می‌افتند.

مسیرهای [پنل مدیریت](#api-fa) از این مسیرها جدا هستند.

<a name="cards-fa"></a>

### اضافه کردن کارت

کارت‌ها در دیتابیس شما ذخیره می‌شوند. برای کارت اول یک seeder بنویسید:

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

<div dir="rtl">

سپس آن را اجرا کنید:

</div>

```shell go rust
laravel db:seed cards
```

```shell php
php artisan db:seed --class=CardSeeder
```

<div dir="rtl">

اگر کارتی از قبل وجود داشته باشد، این seeder کاری انجام نمی‌دهد. بنابراین تغییرهای بعدی شما از بین نمی‌رود. اگر چند کارت دارید، همه را همان‌جا اضافه کنید. مشتری از بین کارت‌هایی که گوشی آن‌ها متصل است یکی را انتخاب می‌کند.

این درگاه فقط بعد از اتصال گوشی‌ای که پیامک بانک به آن می‌آید پرداخت دریافت می‌کند. در اندروید [برنامه را نصب کنید](#app-fa) و [آن را متصل کنید](#connect-fa). در آیفون [یک اتوماسیون بسازید](#iphone-fa).

<a name="account-fa"></a>

### شماره حساب و شبا

بعضی از مشتری‌ها ترجیح می‌دهند پول را به حساب واریز کنند. هر کارت می‌تواند شماره حساب و شبا هم داشته باشد:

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

این دو مقدار همراه کارت در JSON صفحه‌ی مشتری قرار می‌گیرند. پول به همان حساب واریز می‌شود، بنابراین همان پیامک پرداخت را تایید می‌کند.

> [!NOTE]
> انتقال با شبا ممکن است چند ساعت طول بکشد. اگر واریز بیشتر از ۱۵ دقیقه پس از شروع پرداخت برسد، سفارش آن را دستی تایید کنید.

<a name="app-fa"></a>

## برنامه‌ی اندروید

این برنامه پیامک واریز بانک را روی گوشی فروشنده می‌خواند و به اندروید ۸ یا جدیدتر نیاز دارد. برای نصب آن:

1. در گوشی‌ای که پیامک بانک به آن می‌آید، فایل [card-to-card.apk](https://github.com/spirket/laravel-card-to-card/releases/download/app/card-to-card.apk) را دانلود کنید.
2. فایل را باز کنید. اندروید یک بار می‌پرسد که مرورگر اجازه‌ی نصب برنامه دارد یا نه. این اجازه را بدهید.
3. برنامه را باز کنید و یک الگوی قفل بکشید. از این پس، برنامه با همین الگو یا با اثر انگشت و چهره باز می‌شود.

اگر گوشی اجازه‌ی خواندن پیامک را نداد، صفحه‌ی همین برنامه را در تنظیمات اندروید باز کنید، سه‌نقطه‌ی بالای صفحه را بزنید و «اجازه‌ی تنظیمات محدود» یا **Allow restricted settings** را انتخاب کنید. نسخه‌های جدید اندروید این اجازه را برای برنامه‌هایی می‌خواهند که از فروشگاه نصب نشده‌اند.

برای به‌روزرسانی برنامه، فایل جدید را روی نسخه‌ی قبلی نصب کنید. فروشگاه‌های شما در برنامه می‌مانند.

<a name="connect-fa"></a>

## اتصال گوشی اندروید

این دستور را روی سایت اجرا کنید و کد QR آن را تا ۱۰ دقیقه بعد با برنامه اسکن کنید. سایت باید HTTPS داشته باشد:

</div>

```shell go rust
laravel card-to-card:pair "گوشی فروشگاه"
```

```shell php
php artisan card-to-card:pair "گوشی فروشگاه"
```

<div dir="rtl">

سپس برنامه پیامک بانک هر کارت را می‌پرسد. یک پیامک واریز را انتخاب کنید و مبلغی را که برنامه خوانده است بررسی کنید. فهرست پیامک‌ها از گوشی خارج نمی‌شود.

<p><img src="docs/images/app-choose-sms.webp" alt="برنامه می‌پرسد کدام پیامک واریز به کارت است" width="240"> <img src="docs/images/app-reading.webp" alt="برنامه مبلغی را که از پیامک خوانده نشان می‌دهد" width="240"></p>

یک گوشی می‌تواند برای چند فروشگاه کار کند، حتی اگر کارت آن‌ها یکی باشد. هر فروشگاه را به همین روش متصل کنید.

برای دیدن فهرست گوشی‌ها، دستور `card-to-card:phones` را اجرا کنید. برای قطع کردن گوشی گم‌شده، شناسه‌ی آن را به دستور اضافه کنید: `card-to-card:phones --revoke=1`.

<a name="iphone-fa"></a>

## اتصال آیفون

آیفون به برنامه نیاز ندارد. یک اتوماسیون در برنامه‌ی Shortcuts اپل هر پیامک بانک را به سایت شما می‌فرستد و سایت آن را می‌خواند. منظور آیفون فروشنده است و مشتری چیزی نصب نمی‌کند.

برای هر کارتی که پیامک آن به آیفون می‌آید یک کلید بسازید. این دستور شناسه‌ی کارت را می‌گیرد:

</div>

```shell go rust
laravel card-to-card:pair "Shop iPhone" --iphone=1
```

```shell php
php artisan card-to-card:pair "Shop iPhone" --iphone=1
```

<div dir="rtl">

کلید را در پنل خودتان هم می‌توانید بسازید:

</div>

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

در [API](#api-fa)، مقدارهای `card` و `name` را به `POST /iphones` بفرستید. صفحه‌ی نمونه‌ی گوشی‌ها مرحله‌های زیر را با یک دکمه‌ی کپی برای هر مقدار نشان می‌دهد.

<p><img src="docs/images/iphone-page.webp" alt="صفحه‌ی نمونه با مرحله‌های آیفون، نشانی و کلید" width="560"></p>

<a name="automation-fa"></a>

### ساخت اتوماسیون

سایت باید HTTPS داشته باشد. این مرحله‌ها را برای هر کارت یک بار انجام دهید:

1. برنامه‌ی Shortcuts را باز کنید، به **Automation** بروید، **+** را بزنید و **Message** را انتخاب کنید.
2. در **Sender** فرستنده‌ی پیامک بانک را انتخاب کنید. سپس **Run Immediately** را انتخاب کنید. در iOS 27، گزینه‌ی **Confirm Before Run** را خاموش بگذارید و **Automation** را روشن کنید.
3. عملیات **Get Contents of URL** را اضافه کنید و نشانی را در آن بنویسید.
4. جزئیات همین عملیات را باز کنید. **Method** را روی **POST** و **Request Body** را روی **JSON** بگذارید و سه فیلد از نوع **Text** بسازید:

| فیلد | مقدار |
| --- | --- |
| `key` | کلید |
| `text` | **Shortcut Input** و داخل آن **Content** |
| `sender` | **Shortcut Input** و داخل آن **Sender** |

5. اتوماسیون را یک بار با دکمه‌ی پخش اجرا کنید. اگر آیفون پرسید که اجازه‌ی اتصال به سایت شما را دارد یا نه، **Always Allow** را انتخاب کنید. همین درخواست اول آیفون را متصل می‌کند و باید تا ۲۴ ساعت بعد به سایت برسد.

اگر وقتی آیفون قفل است چیزی به سایت نمی‌رسد، جزئیات اتوماسیون را باز کنید و در بخش **Privacy** گزینه‌ی **Allow Running When Locked** را روشن کنید.

<a name="iphone-sms-fa"></a>

### سایت پیامک را چطور می‌خواند

واریزی که از آیفون می‌رسد مانند واریز برنامه‌ی اندروید تشخیص داده می‌شود، با همان ایونت‌ها و همان تصمیم‌ها. سایت مبلغ، زمان، فرستنده و نام واریزکننده را ذخیره می‌کند. متن پیامک هیچ‌وقت ذخیره نمی‌شود و پیامکی که رمز یک‌بارمصرف دارد نادیده گرفته می‌شود.

فیلد `last_sms` هر گوشی نشان می‌دهد آخرین پیام آن چه بوده است:

| `last_sms` | معنی |
| --- | --- |
| `test` | اتوماسیون بدون پیامک به سایت رسیده است |
| `deposit`، `withdrawal` | پیامک خوانده شده است |
| `another_account` | برای حساب دیگری از شما در همان بانک بوده است |
| `unreadable` | شبیه واریز است، ولی مبلغ آن خوانده نشده است. یک الگو به [`sms_patterns`](#settings-fa) اضافه کنید |
| `other` | به پول حساب ربطی نداشته است |

<a name="iphone-differences-fa"></a>

### محدودیت‌های آیفون

- **هر پیامک یک بار ارسال می‌شود.** اگر در همان لحظه آیفون آفلاین یا سایت از دسترس خارج باشد، واریز به سایت نمی‌رسد. پرداخت آن را در پنل خود یا در صفحه‌ی `deposits` از [صفحه‌های نمونه](#samples-fa) دستی تایید کنید.
- **آیفون همیشه آنلاین حساب می‌شود،** چون فقط هنگام رسیدن پیامک درخواست می‌فرستد. تنظیم `phone_timeout` روی آن اثری ندارد. اگر دیگر از آیفون استفاده نمی‌کنید، اتصال آن را قطع کنید.
- **پیامک ازدست‌رفته واریزهای بعدی را نگه می‌دارد.** واریزی که موجودی آن با پیامک قبلی سازگار نباشد منتظر شما می‌ماند. واریزهای بعدی هم منتظر می‌مانند تا یکی از آن‌ها را تایید کنید.
- **اگر در یک بانک چند حساب دارید، شماره حساب را وارد کنید.** شماره حساب را به کارت اضافه کنید تا سایت پیامک حساب‌های دیگر را نادیده بگیرد.
- **هر کارت فقط به یک گوشی نیاز دارد.** اگر اندروید و آیفون هر دو به یک کارت متصل باشند، هر واریز دو بار گزارش می‌شود و گزارش دوم بدون سفارش می‌ماند.

> [!WARNING]
> هر کس کلید را داشته باشد می‌تواند برای همان کارت واریز گزارش کند. ولی نمی‌تواند پرداختی را تایید کند، سفارش‌ها را ببیند یا چیزی را تغییر دهد. اگر کلید لو رفت، گوشی را با `card-to-card:phones --revoke=1` قطع کنید و کلید جدید بسازید.

<a name="panel-fa"></a>

## پنل مدیریت

مدیر فروشگاه می‌تواند در پنل خودتان کارت اضافه کند و گوشی متصل کند. پکیج را در کد خود فراخوانی کنید، یا [API آن](#api-fa) را اضافه کنید و فقط صفحه را بنویسید:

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

- **اضافه کردن کارت:** کارت جدید در برنامه‌ی گوشی ظاهر می‌شود و برنامه پیامک بانک آن را می‌پرسد. مشتری‌ها کارت را پس از آن می‌بینند.
- **حذف کارت:** کارت دیگر پرداخت جدیدی نمی‌گیرد. واریزی که در راه بوده است همچنان تایید می‌شود.
- **تغییر شماره:** شماره‌ی کارت تغییر نمی‌کند. به جای آن، کارت جدید اضافه کنید.
- **مقدار نامعتبر:** شماره کارت یا شبای اشتباه خطایی می‌دهد که نام فیلد را دارد: `*CardError` در Go، ‏`CardError` در Rust و استثنای `WrongCard` در PHP.

کارت‌ها یک دقیقه در کش می‌مانند و هر کدام از این تابع‌ها کش را پاک می‌کند. مستقیم در جدول چیزی ننویسید.

<a name="api-fa"></a>

### API پنل

این API با یک خط اضافه می‌شود. آن را پشت دسترسی مدیر قرار دهید که در این نمونه `ManageShop` است:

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
    .group(laravel_card_to_card::routes::<User>); // کاربر برنامه‌ی شما، که شناسه‌ی او با هر تصمیم ذخیره می‌شود
```

```php
// routes/web.php
use Negahi\CardToCard\Facades\CardToCard;

Route::prefix('admin/card-to-card')->middleware(['auth', 'can:manage-shop'])->group(fn () => CardToCard::routes());
```

<div dir="rtl">

> [!CAUTION]
> هر کس به این API دسترسی داشته باشد تعیین می‌کند پول مشتری‌ها به کدام کارت برود و می‌تواند پرداخت‌ها را تایید کند. اگر مشتری‌ها هم در سایت حساب دارند، ورود به حساب به‌تنهایی کافی نیست.

| درخواست | کاربرد |
| --- | --- |
| `GET /cards` | فهرست `cards`، به شکلی که در ادامه آمده است |
| `POST /cards` | کارتی با `number`، `holder`، `bank`، `account` و `sheba` اضافه می‌کند و همان را برمی‌گرداند. فقط دو فیلد اول الزامی هستند |
| `PUT /cards/1` | همه‌ی این مقدارها را به جز شماره جایگزین می‌کند و کارت را برمی‌گرداند |
| `DELETE /cards/1` | کارت را حذف می‌کند تا پرداخت جدیدی نگیرد |
| `GET /phones` | فهرست `phones`، هر کدام با `id`، `name`، `cards`، `last_seen_at`، `online`، `iphone` و [`last_sms`](#iphone-sms-fa) |
| `POST /phones` | برای گوشی‌ای با این `name` لینک می‌سازد: `phone`، `qr`، `url`، `address`، `code` و `expires_at` |
| `POST /iphones` | برای [آیفونی](#iphone-fa) با این `name` که پیامک `card` به آن می‌آید کلید می‌سازد: `phone`، `address`، `key` و `expires_at` |
| `GET /phones/1` | با `connected` نشان می‌دهد گوشی متصل شده است یا نه |
| `DELETE /phones/1` | گوشی را قطع می‌کند |
| `GET /payments` | فهرست `payments` که منتظر واریز هستند، هر کدام با `payment` (شناسه‌ی خود شما)، `gateway`، `amount`، `payable`، `cards`، `started_at`، `expires_at` و `claimed` |
| `POST /payments/A-7/confirm` | پرداختی را بدون پیامک تایید می‌کند، مثلاً انتقال با شبا |
| `GET /deposits` | فهرست `deposits` که منتظر تصمیم هستند. با `?status=rejected` یا [وضعیت](#facts-fa) دیگر، ۱۰۰ واریز آخر همان وضعیت |
| `POST /deposits/3/confirm` | پرداخت این واریز را تایید می‌کند. اگر واریز پرداختی ندارد، پرداختی را که در `payment` آمده است تایید می‌کند |
| `POST /deposits/3/reject` | واریز را رد می‌کند. مقدار `reason` اختیاری است |

تغییری که پاسخی ندارد وضعیت 204 برمی‌گرداند. اگر چیزی وجود نداشته باشد، پاسخ 404 است. برای واریز یا پرداختی که قبلاً درباره‌ی آن تصمیم گرفته شده است، پاسخ 409 است.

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

فیلد `phone` یکی از این مقدارها را دارد:

| `phone` | معنی |
| --- | --- |
| `online` | مشتری‌ها کارت را می‌بینند |
| `away` | گوشی مدتی است با سایت تماس نگرفته است |
| `none` | هنوز پیامک بانک این کارت در هیچ گوشی‌ای تنظیم نشده است |

برای کارت نامعتبر، پاسخ 422 با `message`، `field` و `taken` برمی‌گردد. اگر کارت دیگری همین شماره را داشته باشد، `taken` برابر `true` است. در مسیرهای وب، توکن CSRF را هم در هدر `X-CSRF-TOKEN` بفرستید.

<a name="samples-fa"></a>

### صفحه‌های نمونه

پکیج چهار صفحه‌ی فارسی دارد که فقط از همین API استفاده می‌کنند و به کتابخانه‌ی JavaScript نیاز ندارند: صفحه‌ی پرداخت، و صفحه‌های مدیر برای کارت‌ها، گوشی‌ها و واریزها. یک دستور آن‌ها را در برنامه‌ی شما کپی می‌کند تا هر طور می‌خواهید تغییرشان دهید:

</div>

```shell go rust
laravel card-to-card:publish views
```

```shell php
php artisan vendor:publish --tag=card-to-card-views
```

<div dir="rtl">

صفحه‌ها در PHP و Rust در `resources/views/vendor/card-to-card` و در Go در `resources/views/card-to-card` قرار می‌گیرند. اسکریپت، استایل و فونت‌ها در `public/vendor/card-to-card` هستند. برای هر صفحه‌ای که لازم دارید یک مسیر بنویسید و صفحه‌های مدیر را پشت همان دسترسی API قرار دهید:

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

اگر مسیرهای شما آدرس دیگری دارند، مقدار `base` را در خط‌های اول `pay.js` و `api.js` تغییر دهید.

<p><img src="docs/images/deposits-page.webp" alt="صفحه‌ی نمونه‌ی واریزهای منتظر تصمیم، با نام واریزکننده" width="560"></p>

<p><img src="docs/images/cards-page.webp" alt="صفحه‌ی نمونه‌ی کارت‌ها، با فهرست و فرم کارت جدید" width="560"></p>

<p><img src="docs/images/connect-page.webp" alt="صفحه‌ی نمونه‌ی اتصال با کد QR، آدرس و کد" width="560"></p>

<a name="own-page-fa"></a>

### لینک اتصال گوشی

اگر صفحه‌ی اتصال گوشی را خودتان می‌نویسید، هر بخش از لینک اتصال را که لازم دارید نشان دهید:

</div>

```go
link, err := cardtocard.Pair(r, "گوشی فروشگاه")
if err != nil {
	return web.Fail(err)
}

link.QR()  // کد QR با فرمت SVG
link.URL() // لینکی که برنامه را روی همان گوشی باز می‌کند
link.Code  // برای نوشتن در برنامه، همراه link.Address

return web.JSON(link).WithHeader("Cache-Control", "no-store") // همه‌ی این‌ها و expires_at
```

```rust
let link = laravel_card_to_card::pair("گوشی فروشگاه").await?;

link.qr()?; // کد QR با فرمت SVG
link.url(); // لینکی که برنامه را روی همان گوشی باز می‌کند
link.code;  // برای نوشتن در برنامه، همراه link.address

Ok(Json(link).with_header("cache-control", "no-store").into_response()) // همه‌ی این‌ها و expires_at
```

```php
$link = CardToCard::pair('گوشی فروشگاه');

$link->qr();   // کد QR با فرمت SVG
$link->url();  // لینکی که برنامه را روی همان گوشی باز می‌کند
$link->code;   // برای نوشتن در برنامه، همراه $link->address

return response()->json($link)->header('Cache-Control', 'no-store'); // همه‌ی این‌ها و expires_at
```

<div dir="rtl">

این لینک یک بار و تا ۱۰ دقیقه کار می‌کند. برای بررسی اینکه گوشی از آن استفاده کرده است یا نه، `Connected` را در Go، ‏`connected` را در Rust یا `CardToCard::connected($link->phone)` را در PHP فراخوانی کنید.

<a name="pay-fa"></a>

## دریافت پرداخت

پرداخت را مانند [هر درگاه دیگر](https://github.com/spirket/laravel-pardakht/blob/main/README.fa.md#pay-fa) شروع و تایید کنید، با درگاه `card-to-card`:

</div>

```go
payment, err := pardakht.Start(r, pardakht.Order{
	ID:          rand.Text(), // برای هر تلاش یک شناسه‌ی جدید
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
    id: Uuid::now_v7().to_string(), // برای هر تلاش یک شناسه‌ی جدید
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
    id: (string) Str::ulid(), // برای هر تلاش یک شناسه‌ی جدید
    amount: Money::toman(250_000),
    callbackUrl: route('payments.callback', $order),
    gateway: 'card-to-card',
));
$order->update(['payment' => $payment->toArray()]);

return Pardakht::redirect($payment);
```

<div dir="rtl">

<a name="page-fa"></a>

### صفحه‌ی مشتری

صفحه‌ی پرداخت با طراحی خود شماست. یک درخواست هر چیزی را که صفحه نشان می‌دهد برمی‌گرداند. مقدار `{token}` همان `Token` پرداختی است که شروع کرده‌اید:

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

مبلغ‌ها به ریال هستند و مشتری باید دقیقاً `payable` را واریز کند. زمان‌ها بر حسب ثانیه‌ی یونیکس هستند. درخواست را هر چند ثانیه تکرار کنید و بر اساس `status` عمل کنید:

| `status` | معنی |
| --- | --- |
| `pending` | مشتری هنوز مهلت پرداخت دارد |
| `review` | پول واریز شده و منتظر تصمیم فروشگاه است |
| `paid` | تایید شده است. مشتری را به `back_url` بفرستید تا پرداخت را در آن‌جا تایید کنید |
| `expired` | مهلت تمام شده است. واریزی که دیر برسد همچنان می‌تواند آن را تایید کند |

وقتی مشتری می‌گوید واریز کرده است، درخواست `POST /card-to-card/payments/{token}/claim` را بفرستید. این کار پرداخت را به بالای فهرست فروشگاه می‌برد. در کد خودتان از `Payment` و `Claim` در Go، ‏`payment` و `claim` در Rust یا `CardToCard::payment()` و `CardToCard::claim()` در PHP استفاده کنید.

در SPA می‌توانید پرداخت را در همان صفحه نشان دهید، با توکنی که از API خودتان می‌آید. برای صفحه‌ای با آدرس جدا، مانند [صفحه‌ی نمونه](#samples-fa)، مقدار `pay_url` را در [تنظیمات](#settings-fa) برابر `https://shop.example/pay/{token}` قرار دهید. در این حالت، مشتری مانند هر درگاه دیگر به آن آدرس منتقل می‌شود.

<p><img src="docs/images/pay-page.webp" alt="صفحه‌ی پرداخت نمونه با مبلغ و دو کارت" width="280"></p>

<a name="deliver-fa"></a>

### تحویل سفارش

مشتری ممکن است پیش از تایید واریز صفحه را ببندد. برای اینکه سفارش در این حالت هم تحویل داده شود، به این ایونت گوش دهید:

</div>

```go
// listeners/deliver_order.go
func DeliverOrder(ctx context.Context, event cardtocard.PaymentConfirmed) error {
	// event.PaymentID همان شناسه است که به pardakht.Start دادید.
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
    // event.payment_id همان شناسه است که به laravel_pardakht::start دادید.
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
    // $event->paymentId همان شناسه است که به Pardakht::start دادید.
    $order = Order::where('payment->id', $event->paymentId)->firstOrFail();
    $payment = Pardakht::verify(Payment::fromArray($order->payment), null);
    // پرداخت را ذخیره کنید و سفارش را یک بار تحویل دهید.
});
```

<div dir="rtl">

وقتی واریزی منتظر تصمیم یک نفر باشد، پکیج ایونت `DepositNeedsReview` را هم ارسال می‌کند. این ایونت‌ها در همان درخواستی اجرا می‌شوند که واریز را گزارش کرده است، بنابراین کارهای طولانی را به صف بفرستید.

اگر سرور درست پس از تایید پرداخت از کار بیفتد، این ایونت شاید هیچ‌وقت اجرا نشود. در یک کار زمان‌بندی‌شده، سفارش‌های پرداخت‌نشده‌ی چند روز اخیر را هم با همین کد verify کنید.

<a name="decide-fa"></a>

## تایید در برنامه‌ی خودتان

به‌طور پیش‌فرض، واریزی که مبلغ آن دقیقاً برابر یک پرداخت است با گزارش گوشی تایید می‌شود. برای اینکه تصمیم در پنل خودتان و با دسترسی‌های خودتان گرفته شود، در [تنظیمات](#settings-fa) مقدار `confirm` را `application` بگذارید:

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

در این حالت، برنامه‌ی گوشی فقط واریزها را گزارش می‌کند. دکمه‌ی تایید ندارد و سایت هم تایید گوشی را نمی‌پذیرد. پرداخت فقط بعد از تصمیم برنامه‌ی شما انجام‌شده حساب می‌شود:

1. واریزی با مبلغ یک پرداخت می‌رسد و پکیج ایونت `DepositMatched` را ارسال می‌کند. صفحه‌ی مشتری `review` را نشان می‌دهد.
2. برنامه‌ی شما به کسی که اجازه‌ی تصمیم دارد خبر می‌دهد.
3. آن شخص واریز را تایید یا رد می‌کند. پس از تایید، پکیج `PaymentConfirmed` را ارسال می‌کند.

</div>

```go
// listeners/tell_accountant.go
func TellAccountant(ctx context.Context, event cardtocard.DepositMatched) error {
	// event.Deposit اطلاعات پیامک را دارد و event.PaymentID شناسه‌ی خود شماست.
	return notification.Send(ctx, accountant, DepositCame{ID: event.Deposit.ID, Payment: event.PaymentID})
}

// در پنل شما، پشت بررسی دسترسی خودتان:
done, err := cardtocard.Confirm(r, id, cardtocard.Decision{By: user.Email})
done, err := cardtocard.Reject(r, id, cardtocard.Decision{By: user.Email, Reason: "در صورت‌حساب بانک نبود"})
```

```rust
// src/listeners/tell_accountant.rs
#[listener]
pub async fn tell_accountant(event: Event<DepositMatched>) -> laravel::Result<()> {
    // event.deposit اطلاعات پیامک را دارد و event.payment_id شناسه‌ی خود شماست.
    accountant().await?.notify(DepositCame::new(&event.deposit, &event.payment_id)).await
}

// در پنل شما، پشت بررسی دسترسی خودتان:
let done = confirm(id, Decision { by: Some(user.email.clone()), ..Default::default() }).await?;
let done = reject(id, Decision { by: Some(user.email.clone()), reason: Some("در صورت‌حساب بانک نبود".into()), ..Default::default() }).await?;
```

```php
use Negahi\CardToCard\Events\DepositMatched;
use Negahi\CardToCard\Facades\CardToCard;

Event::listen(function (DepositMatched $event) {
    // $event->deposit اطلاعات پیامک را دارد و $event->paymentId شناسه‌ی خود شماست.
    $accountant->notify(new DepositCame($event->deposit, $event->paymentId));
});

// در پنل شما، پشت بررسی دسترسی خودتان:
$done = CardToCard::confirm($id, by: $user->email);
$done = CardToCard::reject($id, by: $user->email, reason: 'در صورت‌حساب بانک نبود');
```

<div dir="rtl">

اگر قبلاً درباره‌ی واریز تصمیم گرفته شده باشد، این تابع‌ها `false` برمی‌گردانند. [API](#api-fa) و صفحه‌ی نمونه‌ی واریزها هم همین کار را انجام می‌دهند و شناسه‌ی کاربر واردشده را ذخیره می‌کنند.

- **واریزی که با هیچ پرداختی مطابقت ندارد** ایونت `DepositNeedsReview` را ارسال می‌کند. آن را با شناسه‌ی پرداختش تایید کنید: `PaymentID` در Go، ‏`payment_id` در Rust و آرگومان دوم در PHP.
- **پرداختی که پیامک ندارد،** مانند انتقال با شبا، با `ConfirmPayment` در Go، ‏`confirm_payment` در Rust یا `CardToCard::confirmPayment()` در PHP تایید می‌شود.

در این حالت، `review_above`، `check_balance` و کلید داخل برنامه‌ی گوشی اثری ندارند، چون برنامه‌ی شما درباره‌ی هر واریز تصمیم می‌گیرد.

<a name="facts-fa"></a>

### فیلدهای واریز

همه‌ی اطلاعات واریز در هر ایونت وجود دارد. API و تابع‌ها هم همین اطلاعات را برمی‌گردانند. مقداری که در پیامک بانک نباشد `null` است و هیچ‌وقت حذف یا حدس زده نمی‌شود:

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

| فیلد | توضیح |
| --- | --- |
| `amount` | مبلغ دقیق واریز، به ریال |
| `received_at` | زمان پیامک، بر حسب ثانیه‌ی یونیکس |
| `payer_card` | چهار رقم آخر کارت واریزکننده |
| `payer_name` | نام واریزکننده |
| `balance_follows` | موجودی با پیامک قبلی سازگار است یا نه. `false` یعنی پیامک شاید جعلی باشد و `null` یعنی قابل تشخیص نیست |
| `payment` | شناسه‌ی خود شما برای پرداختی که این مبلغ را دارد یا با این واریز پرداخت شده است |
| `status` | `review` منتظر تصمیم است و پرداخت دارد. `unmatched` منتظر تصمیم است و پرداخت ندارد. `matched` پرداخت را تایید کرده است. `rejected` و `dismissed` برای هیچ پرداختی نبوده‌اند. `held` برای کارتی است که [چند فروشگاه](#connect-fa) دارند |

`payer_card` و `payer_name` به آخرین نسخه‌ی برنامه‌ی گوشی نیاز دارند.

<a name="audit-fa"></a>

### ثبت تصمیم‌ها

پکیج هر تصمیم را در دیتابیس شما ذخیره می‌کند. واریز فیلدهای `decided_by`، `decided_at` و `reason` را دارد و پرداخت فیلد `decided_by` را. اگر تصمیم در برنامه‌ی گوشی گرفته شده باشد، `decided_by` همان گوشی است، مانند `phone:3`.

اگر گزارش جداگانه‌ای نگه می‌دارید، ایونت `PaymentConfirmed` هم `by`، `byHand` و واریز را دارد. اگر پیامکی وجود نداشته باشد، واریز `null` است.

<a name="match-fa"></a>

## روش تشخیص واریز

پکیج به مبلغ هر سفارش ۱ تا ۹۹۹ تومان اضافه می‌کند و هیچ‌وقت چیزی از آن کم نمی‌کند. تا ۱۵ دقیقه هیچ پرداخت دیگری همان مبلغ را نمی‌گیرد، بنابراین خود مبلغ مشخص می‌کند که واریز برای کدام پرداخت است.

مبلغی که در سه روز اخیر استفاده شده باشد فقط وقتی دوباره استفاده می‌شود که مبلغ دیگری نزدیک آن قیمت نمانده باشد. در این حالت، اول مبلغی انتخاب می‌شود که از همه زودتر آزاد شده است. مبلغ مشتریانی که گفته‌اند پرداخت کرده‌اند آخر از همه انتخاب می‌شود. اگر فروشگاه شما روزانه بیش از حدود ۳۰۰ سفارش با یک قیمت دارد، [`max_extra`](#list-fa) را بیشتر کنید تا واریزی که خیلی دیر می‌رسد سفارش مشتری دیگری را پرداخت نکند.

| اتفاق | کاری که پکیج می‌کند |
| --- | --- |
| مشتری مبلغ دقیق را واریز می‌کند | پرداخت خودکار تایید می‌شود، یا اگر تنظیم کرده باشید منتظر [برنامه‌ی شما](#decide-fa) می‌ماند |
| پیامک پس از مهلت ۱۰ دقیقه‌ای مشتری می‌رسد | تا ۱۵ دقیقه از شروع، همچنان تایید می‌شود |
| گوشی آفلاین بوده است | زمان پیامک ملاک است، نه زمان رسیدن آن به سایت. برنامه‌ی اندروید واریز را پس از اتصال دوباره می‌فرستد |
| مشتری مبلغ را گرد می‌کند | واریز منتظر می‌ماند تا سفارش آن را انتخاب کنید |
| موجودی پیامک با پیامک قبلی سازگار نیست | واریز منتظر شما می‌ماند، چون پیامک شاید جعلی باشد |
| مبلغ از سقفی که گذاشته‌اید بیشتر است | همیشه منتظر شما می‌ماند |

وقتی هیچ گوشی‌ای متصل نباشد، یا گوشی اندروید ۶۰ دقیقه با سایت تماس نگرفته باشد، درگاه پرداخت جدید نمی‌پذیرد. به این ترتیب، مشتری وقتی کسی واریز را نمی‌بیند پولی پرداخت نمی‌کند.

<a name="daily-fa"></a>

## کار روزانه با برنامه

صفحه‌ی اول ابتدا کارهایی را که به شما نیاز دارند و سپس پرداخت‌های منتظر واریز را نشان می‌دهد.

<p><img src="docs/images/app-home.webp" alt="کارهای شما و پرداخت‌های منتظر" width="240"> <img src="docs/images/app-deposit.webp" alt="واریز بدون سفارش و سفارش‌هایی که شاید برای آن‌ها باشد" width="240"> <img src="docs/images/app-unread.webp" alt="با زدن روی مبلغ، برنامه پیامک جدید را یاد می‌گیرد" width="240"></p>

- **کارهای شما** بالای صفحه است: واریز بدون سفارش، پیامکی که خوانده نشده یا اجازه‌ای که لازم است.
- **تایید دستی پرداخت:** وقتی پول را در حساب خود می‌بینید، پرداخت منتظر را دستی تایید کنید.
- **معرفی پیامک جدید:** روی مبلغ پیامک بزنید. برنامه پیامک‌های مشابه بعدی را خودکار می‌خواند.
- **خاموش کردن تایید خودکار:** اگر می‌خواهید هر واریز را خودتان تایید کنید، تایید خودکار آن فروشگاه را خاموش کنید.
- **سلامت فروشگاه:** این بخش نشان می‌دهد چه چیزی مانع تایید خودکار شده است و دکمه‌ای برای رفع آن دارد.

اگر فروشگاه [در پنل خودش تایید می‌کند](#decide-fa)، برنامه دکمه‌ی تایید ندارد و فقط واریزهای آن را گزارش می‌کند.

<a name="settings-fa"></a>

## تنظیمات

تنظیمات را برنامه‌ی شما می‌دهد، مثلاً از جدولی که مدیر سایت ویرایش می‌کند. پکیج چیزی از `.env` نمی‌خواند. در هر عملیات، پکیج تابع شما را فراخوانی می‌کند و نتیجه‌ی آن را نگه نمی‌دارد. بنابراین هر تغییر بلافاصله اعمال می‌شود، حتی در Octane و workerهای صف:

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

<a name="fixed-fa"></a>

### تنظیمات ثابت

هر تنظیمی که تابع شما برنگرداند از تنظیمات ثابت خوانده می‌شود. در PHP، این تنظیمات در `config/card-to-card.php` هستند. برای ساختن این فایل، دستور `php artisan vendor:publish --tag=card-to-card-config` را اجرا کنید. مقدار خالی یعنی آن گزینه تنظیم نشده است. در Go و Rust، این تنظیمات در کد هستند:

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

<a name="list-fa"></a>

### همه‌ی گزینه‌ها

نام‌ها در Rust مانند PHP هستند، به جز `pay_for` و `reserve_for`:

| PHP | Go | پیش‌فرض | کاربرد |
| --- | --- | --- | --- |
| `shop` | `Shop` | نام برنامه‌ی لاراول | نام فروشگاه در JSON مشتری و برنامه‌ی گوشی |
| `logo` | `Logo` | ندارد | آدرس یک لوگوی مربع |
| `pay_url` | `PayURL` | ندارد | صفحه‌ای که مشتری در آن پرداخت می‌کند، با `{token}` |
| `confirm` | `Confirm` | `phone` | چه کسی واریز را تایید می‌کند: `phone` یا [`application`](#decide-fa) |
| `minutes` | `PayFor` | ۱۰ دقیقه | مهلت پرداخت مشتری |
| `reserve_minutes` | `ReserveFor` | ۱۵ دقیقه | مدتی که پرداخت دیگری همان مبلغ را نمی‌گیرد |
| `max_extra` | `MaxExtra` | 999 | بیشترین مبلغی که به سفارش اضافه می‌شود، به تومان |
| `review_above` | `ReviewAbove` | ندارد | پرداخت از این مبلغ به بالا همیشه منتظر شما می‌ماند. در PHP به تومان است |
| `check_balance` | `CheckBalance` | `true` | واریزی که موجودی آن با پیامک قبلی سازگار نیست منتظر بماند یا نه |
| `phone_timeout` | `PhoneTimeout` | ۶۰ دقیقه | اگر گوشی اندروید این مدت با سایت تماس نگیرد، درگاه پرداخت جدید نمی‌پذیرد |
| `sms_patterns` | `SMSPatterns` | ندارد | عبارت‌های منظم برای پیامک‌های غیرمعمول، با گروه‌های `amount`، `balance`، `account`، `unit`، `payerCard` و `payerName`. فقط اولی الزامی است |
| `connection` | `Connection` | پیش‌فرض برنامه | اتصال دیتابیس جدول‌ها |
| `tables` | `Tables` | بخش بعد | نام جدول‌ها |

`connection` و `tables` فقط در تنظیمات ثابت قرار می‌گیرند، چون مایگریشن‌ها هم به آن‌ها نیاز دارند. کارت‌ها در تنظیمات نیستند و [در دیتابیس شما](#cards-fa) ذخیره می‌شوند.

<a name="columns-fa"></a>

### نام و ستون‌های جدول‌ها

نام‌ها را پیش از کپی کردن مایگریشن‌ها تغییر دهید. در PostgreSQL، نام جدول می‌تواند schema هم داشته باشد. این schema باید از قبل وجود داشته باشد:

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

در PHP، مایگریشن‌ها این نام‌ها را هنگام اجرا می‌خوانند. در Go و Rust، دستور انتشار آن‌ها را در فایل‌ها می‌نویسد.

جدول‌های Go و Rust یکسان هستند، ولی جدول‌های PHP با آن‌ها فرق دارند: ستون `card` در `card_to_card_amounts` فقط در PHP وجود دارد. با اینکه نام مایگریشن‌ها یکی است، برنامه‌ی PHP و برنامه‌ی Go یا Rust نمی‌توانند از یک جدول مشترک استفاده کنند. برای انتقال فروشگاه به زبان دیگر، جدول‌های جدید بسازید. مبلغ‌ها به ریال هستند. زمان‌هایی که نامشان به `_at` ختم می‌شود بر حسب ثانیه‌ی یونیکس هستند، به جز `created_at` و `updated_at`.

| جدول | ستون‌ها |
| --- | --- |
| `card_to_card_payments` | `id`، `token`، `payment_id` (شناسه‌ی خود شما)، `gateway`، `card`، `cards`، `amount`، `payable`، `callback_url`، `status`، `started_at`، `expires_at`، `reserved_until`، `claimed_at`، `paid_at`، `decided_by`، `created_at`، `updated_at` |
| `card_to_card_deposits` | `id`، `device_id`، `sms_id`، `card`، `sender`، `amount`، `balance_follows`، `payer_card`، `payer_name`، `status`، `card_to_card_payment_id`، `received_at`، `decided_by`، `decided_at`، `reason`، `created_at`، `updated_at` |
| `card_to_card_cards` | `id`، `number`، `holder`، `bank`، `account`، `sheba`، `removed_at`، `created_at`، `updated_at` |
| `card_to_card_devices` | گوشی‌ها: `id`، `name`، `code_hash`، `code_expires_at`، `public_key`، `key_hash`، `heard`، `cards`، `last_seen_at`، `revoked_at`، `created_at`، `updated_at` |
| `card_to_card_amounts` | `id`، `payable`، `reserved_until` و در PHP ستون `card`. ایندکس یکتای آن نمی‌گذارد دو پرداخت یک مبلغ داشته باشند |
| `card_to_card_options` | `name`، `value`: چیزی که فروشنده در برنامه‌ی گوشی تغییر می‌دهد |

می‌توانید در مایگریشن‌های خودتان ستون و ایندکس اضافه کنید. این ستون‌ها و ایندکس‌های یکتا را حذف نکنید، چون پکیج به آن‌ها نیاز دارد.

<a name="prune-fa"></a>

### حذف ردیف‌های قدیمی

پکیج هیچ‌وقت پرداخت‌ها و واریزها را حذف نمی‌کند. در فروشگاه‌های بزرگ، ردیف‌های قدیمی را با یک کار زمان‌بندی‌شده حذف کنید. این مثال یک سال را نگه می‌دارد و از ایندکس‌های جدول‌ها استفاده می‌کند:

</div>

```go
// In laravel.Options of your main.go. It needs "go.laravel.com/schedule" and "go.laravel.com/db".
Schedule: func(_ context.Context, s *schedule.Schedule) {
	s.Call("delete-old-payments", func(ctx context.Context) error {
		old := time.Now().AddDate(-1, 0, 0).Unix()
		if _, err := db.Table("card_to_card_payments").WhereIn("status", []string{"pending", "paid"}).
			Where("started_at", "<", old).Delete(ctx); err != nil {
			return err
		}
		_, err := db.Table("card_to_card_deposits").WhereIn("status", []string{"matched", "unmatched", "review", "held", "dismissed", "rejected"}).
			Where("received_at", "<", old).Delete(ctx)

		return err
	}).Hourly()
},
```

```rust
use laravel::db::{self, col};
use laravel::time::ToSpan;

// In the ApplicationBuilder of your application:
.with_schedule(|schedule, _| {
    schedule.call(|| async {
        let old = (laravel::now() - 1.year()).timestamp().as_second();
        db::table("card_to_card_payments")
            .filter(col("status").is_in(["pending", "paid"]) & col("started_at").lt(old))
            .delete()
            .await?;
        db::table("card_to_card_deposits")
            .filter(col("status").is_in(["matched", "unmatched", "review", "held", "dismissed", "rejected"]) & col("received_at").lt(old))
            .delete()
            .await?;

        laravel::Result::Ok(())
    }).hourly();
})
```

```php
// routes/console.php
Schedule::call(function () {
    $old = now()->subYear()->getTimestamp();
    DB::table('card_to_card_payments')->whereIn('status', ['pending', 'paid'])->where('started_at', '<', $old)->delete();
    DB::table('card_to_card_deposits')->whereIn('status', ['matched', 'unmatched', 'review', 'held', 'dismissed', 'rejected'])
        ->where('received_at', '<', $old)->delete();
})->hourly();
```

<div dir="rtl">

اگر جدول‌ها از قبل چند میلیون ردیف قدیمی دارند، بار اول آن‌ها را بخش‌بخش حذف کنید، مثلاً هر بار یک ماه. پرداختی که حذف شده باشد دیگر verify نمی‌شود، بنابراین نتیجه‌ی آن را در سفارش خودتان نگه دارید. بقیه‌ی جدول‌ها کوچک می‌مانند و نیازی به حذف ندارند.

<a name="safety-fa"></a>

## امنیت

- **کلیدها:** کلیدی که درخواست‌های گوشی اندروید را امضا می‌کند از گوشی خارج نمی‌شود و سایت فقط کلید عمومی را ذخیره می‌کند. برای آیفون، سایت فقط هش کلید را ذخیره می‌کند.
- **پیامک‌ها:** برنامه از پیامک واریز فقط مبلغ، زمان، فرستنده و سازگار بودن موجودی را می‌فرستد. اگر نام و چهار رقم آخر کارت واریزکننده در پیامک باشد، آن‌ها را هم می‌فرستد. هیچ پیامک دیگری از گوشی اندروید خارج نمی‌شود. [آیفون](#iphone-fa) پیامک بانکی را که انتخاب کرده‌اید می‌فرستد و سایت متن آن را ذخیره نمی‌کند.
- **قفل برنامه:** برنامه با الگو، اثر انگشت یا چهره باز می‌شود و یک دقیقه پس از خروج قفل می‌شود. این قفل فقط از برنامه محافظت می‌کند. پیامک‌های بانک در برنامه‌ی پیامک گوشی هم هستند، بنابراین خود گوشی را هم قفل کنید.
- **پیامک جعلی:** فرستنده‌ی پیامک را می‌توان جعل کرد. به همین دلیل، واریزی که موجودی آن با پیامک قبلی سازگار نباشد منتظر شما می‌ماند. برای اینکه مبلغ‌های بزرگ همیشه بررسی شوند، `review_above` را تنظیم کنید یا [در برنامه‌ی خودتان تایید کنید](#decide-fa).
- **گوشی گم‌شده:** گوشی را با دستور `card-to-card:phones --revoke=1` یا در پنل مدیریت قطع کنید.

<a name="upgrade-fa"></a>

## به‌روزرسانی

همه‌ی تغییرات در [CHANGELOG](https://github.com/spirket/laravel-card-to-card/blob/main/CHANGELOG.md) آمده است. نسخه‌های زیر به تغییر در برنامه‌ی شما نیاز دارند:

<a name="to-eight-fa"></a>

### به‌روزرسانی به 0.8

- **مایگریشن‌ها:** [مایگریشن‌ها را دوباره منتشر](#tables-fa) و اجرا کنید. پکیج به مایگریشن جدید نیاز دارد که دو ستون به جدول گوشی‌ها اضافه می‌کند.
- **صفحه‌های نمونه:** اگر از صفحه‌ی نمونه‌ی گوشی‌ها استفاده می‌کنید، `phones`، `phones.js` و `style.css` را دوباره کپی کنید تا مرحله‌های آیفون به آن اضافه شود.

اگر از نسخه‌ای قدیمی‌تر از 0.7.2 به‌روزرسانی می‌کنید، همین دستور مایگریشنی را هم کپی می‌کند که دو ایندکس به جدول پرداخت‌ها اضافه می‌کند. در PostgreSQL، تا پایان اجرای آن هیچ پرداختی شروع یا تایید نمی‌شود. این کار در یک اندازه‌گیری با ۵ میلیون پرداخت ۱۱ ثانیه طول کشید. در فروشگاه‌های بزرگ، آن را در ساعت خلوت اجرا کنید.

<a name="to-seven-fa"></a>

### به‌روزرسانی به 0.7

1. [مایگریشن‌ها را منتشر](#tables-fa) و اجرا کنید. نام آن‌ها تغییر نکرده است، بنابراین جدول‌های شما می‌مانند و فقط ستون‌های جدید اضافه می‌شوند.
2. [مسیرهای](#routes-fa) گوشی و مشتری را اضافه کنید. با پیشوند `card-to-card` یا مقدار قبلی `CARD_TO_CARD_PATH`، گوشی‌های متصل همچنان متصل می‌مانند.
3. متغیرهای `CARD_TO_CARD_…` را به [تنظیمات](#settings-fa) منتقل کنید، چون پکیج دیگر آن‌ها را نمی‌خواند. در PHP، اگر نسخه‌ای از فایل تنظیمات دارید، آن را دوباره منتشر کنید.
4. پرداخت را در صفحه‌ی خودتان نشان دهید یا [صفحه‌های نمونه](#samples-fa) را منتشر کنید و `pay_url` را برابر آدرس صفحه قرار دهید.
5. در Rust، از `CardToCardServiceProvider::new()` و از `routes::<User>` با مدل کاربر خودتان استفاده کنید.

<a name="to-six-fa"></a>

### به‌روزرسانی به 0.6

1. کارت‌ها را از `.env` یا تنظیمات به [یک seeder](#cards-fa) منتقل کنید. مایگریشن‌ها و سپس seeder را اجرا کنید. کارت‌هایی که مدیر در نسخه‌ی 0.5.0 اضافه کرده است می‌مانند.
2. در برنامه‌ی گوشی، فروشگاه را حذف و دوباره متصل کنید و پیامک بانک هر کارت را انتخاب کنید، چون شناسه‌ی کارت‌ها تغییر کرده است. این کار را وقتی انجام دهید که پرداخت بازی وجود ندارد، یا آن پرداخت را دستی تایید کنید.
3. صفحه‌های مدیر خود پکیج، مانند `Phones::routes()` و `Cards::routes()`، را با [API](#api-fa) جایگزین کنید.

<a name="notes-fa"></a>

## برنامه‌های آینده و مشارکت

این امکانات برای نسخه‌های بعدی در نظر گرفته شده‌اند: عکس رسید مشتری، فهرست پرداخت‌ها با فیلتر و گزارش ماهانه.

پکیج متن‌باز است. برنامه‌ی اندروید رایگان است و کد آن عمومی نیست. برای کار روی خود پکیج، [CONTRIBUTING.md](https://github.com/spirket/laravel-card-to-card/blob/main/CONTRIBUTING.md) را بخوانید.

## مجوز

یکی از پکیج‌های [اسپرکت](https://spirket.github.io/fa/)، ساخته‌ی [مرتضی نگهی](https://github.com/m-negahi). [MIT](LICENSE).

</div>
