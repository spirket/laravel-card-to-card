# نصب Laravel Card to Card در PHP، Go یا Rust

درگاه، جدول‌ها و مسیرها را به برنامه‌ی خود اضافه کنید و کارت اول را با یک seeder ثبت کنید.

این پکیج با لاراول ۱۰ تا ۱۳ روی PHP 8.1 یا جدیدتر، ‎Laravel Go‎ نسخه‌ی 0.5 یا جدیدتر و ‎Laravel Rust‎ نسخه‌ی 0.6 یا جدیدتر کار می‌کند. آن را با ابزار زبان خود نصب کنید:


```shell
go get github.com/spirket/laravel-card-to-card
```

```shell
cargo add laravel-pardakht laravel-card-to-card
```

```shell
composer require spirket/laravel-card-to-card
```


در Go و Rust، درگاه و پکیج را در برنامه ثبت کنید. در PHP، لاراول پکیج را خودش پیدا می‌کند و کار دیگری لازم نیست:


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


پکیج به‌خودی‌خود جدول، مسیر یا صفحه‌ای اضافه نمی‌کند. هر کدام را که لازم دارید در مرحله‌های بعد اضافه کنید.

## انتشار مایگریشن‌ها

مایگریشن‌ها را در برنامه‌ی خود کپی کنید، آن‌ها را مرور کنید و اجرا کنید:


```shell
laravel card-to-card:publish migrations
laravel migrate
```

```shell
php artisan vendor:publish --tag=card-to-card-migrations
php artisan migrate
```


فایل‌ها در `database/migrations` قرار می‌گیرند و فایلی که از قبل وجود داشته باشد تغییر نمی‌کند. در Go، خط‌هایی را که دستور چاپ می‌کند به `All` در `database/migrations/migrations.go` اضافه کنید. برای استفاده از نام جدول، schema یا اتصال دیگر، پیش از کپی کردن فایل‌ها [تنظیمات آن را تغییر دهید](../settings/#columns).

در PHP، دستور `vendor:publish` سه برچسب دارد:

- `card-to-card-migrations` برای مایگریشن‌ها.
- `card-to-card-views` برای [صفحه‌های نمونه](../panel/#samples).
- `card-to-card-config` برای [تنظیمات](../settings/index.md).

## اضافه کردن مسیرها

گوشی و صفحه‌ی مشتری درخواست‌های خود را به این مسیرها می‌فرستند. این مسیرها به session و توکن CSRF نیاز ندارند. برنامه درخواست‌هایش را امضا می‌کند و هر پرداخت با توکن بلند خود شناخته می‌شود:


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


> [!WARNING]
> گوشی‌ها به همین آدرس متصل می‌شوند. اگر `card-to-card` را بعداً تغییر دهید، گوشی‌های متصل از کار می‌افتند.

مسیرهای [پنل مدیریت](../panel/#api) از این مسیرها جدا هستند.

## اضافه کردن کارت

کارت‌ها در دیتابیس شما ذخیره می‌شوند. برای کارت اول یک seeder بنویسید:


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


سپس آن را اجرا کنید:


```shell
laravel db:seed cards
```

```shell
php artisan db:seed --class=CardSeeder
```


اگر کارتی از قبل وجود داشته باشد، این seeder کاری انجام نمی‌دهد. بنابراین تغییرهای بعدی شما از بین نمی‌رود. اگر چند کارت دارید، همه را همان‌جا اضافه کنید. مشتری از بین کارت‌هایی که گوشی آن‌ها متصل است یکی را انتخاب می‌کند.

این درگاه فقط بعد از اتصال گوشی‌ای که پیامک بانک به آن می‌آید پرداخت دریافت می‌کند. در اندروید [برنامه را نصب کنید](../app/index.md) و [آن را متصل کنید](../connect/index.md). در آیفون [یک اتوماسیون بسازید](../iphone/index.md).

## شماره حساب و شبا

بعضی از مشتری‌ها ترجیح می‌دهند پول را به حساب واریز کنند. هر کارت می‌تواند شماره حساب و شبا هم داشته باشد:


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


این دو مقدار همراه کارت در JSON صفحه‌ی مشتری قرار می‌گیرند. پول به همان حساب واریز می‌شود، بنابراین همان پیامک پرداخت را تایید می‌کند.

> [!NOTE]
> انتقال با شبا ممکن است چند ساعت طول بکشد. اگر واریز بیشتر از ۱۵ دقیقه پس از شروع پرداخت برسد، سفارش آن را دستی تایید کنید.

