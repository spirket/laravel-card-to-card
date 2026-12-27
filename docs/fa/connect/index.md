# اتصال گوشی به سایت

یک کد QR اسکن کنید و پیامک بانک هر کارت را به برنامه نشان دهید.

این دستور را روی سایت اجرا کنید و کد QR آن را تا ۱۰ دقیقه بعد با برنامه اسکن کنید. سایت باید HTTPS داشته باشد.


```shell
laravel card-to-card:pair "گوشی فروشگاه"
```

```shell
php artisan card-to-card:pair "گوشی فروشگاه"
```


بعد پیامک بانک هر کارت را در برنامه نشان دهید. فهرست پیامک‌ها از گوشی بیرون نمی‌رود.

<p><img src="https://spirket.github.io/laravel-card-to-card/images/app-choose-sms.webp" alt="برنامه می‌پرسد کدام پیامک واریز به کارت است" width="240"> <img src="https://spirket.github.io/laravel-card-to-card/images/app-reading.webp" alt="برنامه مبلغی را که از پیامک خوانده نشان می‌دهد" width="240"></p>

یک گوشی می‌تواند برای چند فروشگاه کار کند، حتی اگر کارتشان یکی باشد. هر فروشگاه را به همین روش وصل کنید.

دستور `card-to-card:phones` گوشی‌ها را نشان می‌دهد و با `--revoke=1` گوشی گم‌شده قطع می‌شود.

