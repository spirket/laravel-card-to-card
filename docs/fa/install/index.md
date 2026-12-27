# نصب پکیج در لاراول

درگاه را به برنامه‌ی لاراول اضافه کنید و کارت خود را بنویسید.

این پکیج یک درگاه به نام `card-to-card` به [laravel-pardakht](https://github.com/spirket/laravel-pardakht) اضافه می‌کند. پس کد شما همان کد زرین‌پال یا درگاه بانک است. با PHP 8.1 به بالا و لاراول ۱۰ تا ۱۳ کار می‌کند.


```shell
composer require spirket/laravel-card-to-card
php artisan migrate
```


کارت خود را در `.env` بنویسید:


```ini
CARD_TO_CARD_CARD=6037991234567893
CARD_TO_CARD_HOLDER="سارا احمدی"
CARD_TO_CARD_BANK="بانک ملی"
CARD_TO_CARD_LOGO=https://shop.example/logo.png
```


لوگو اختیاری است. برای بیش از یک کارت، تنظیمات را با `php artisan vendor:publish --tag=card-to-card-config` منتشر کنید و هر کارت را به `cards` اضافه کنید. مشتری از بین کارت‌هایی که گوشی‌شان وصل است یکی را انتخاب می‌کند.

بعد [برنامه را نصب کنید](../app/index.md)، روی گوشی‌ای که پیامک بانک به آن می‌آید، و [آن را وصل کنید](../connect/index.md). تا آن موقع این درگاه پرداختی نمی‌گیرد.

