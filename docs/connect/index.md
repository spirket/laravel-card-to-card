# Connect an Android phone to your site

Scan a QR code with the app, and choose the bank's SMS of each card.

Run this command on your site, and scan its QR code with the app within 10 minutes. Your site must use HTTPS:

```shell
laravel card-to-card:pair "Shop phone"
```

```shell
php artisan card-to-card:pair "Shop phone"
```

The app then asks for the bank's SMS of each card. Choose one deposit SMS, and check the amount that the app reads. The list of messages stays on the phone.

<p><img src="https://spirket.github.io/laravel-card-to-card/images/app-choose-sms.webp" alt="The app asks which SMS is a deposit to the card" width="240"> <img src="https://spirket.github.io/laravel-card-to-card/images/app-reading.webp" alt="The app shows the amount that it read in the SMS" width="240"></p>

One phone may serve several shops, even when they share a card. Connect each shop in the same way.

To list the phones, run `card-to-card:phones`. To disconnect a lost phone, add its ID: `card-to-card:phones --revoke=1`.

