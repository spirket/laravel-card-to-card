# Connect the phone to your site

Scan a QR code, and show the app the bank's SMS of each card.

Run this on your site, and scan its QR code with the app within 10 minutes. The site needs HTTPS.

```shell
laravel card-to-card:pair "Shop phone"
```

```shell
php artisan card-to-card:pair "Shop phone"
```

Then show the app the bank's SMS of each card. The list of messages stays on the phone.

<p><img src="https://spirket.github.io/laravel-card-to-card/images/app-choose-sms.webp" alt="The app asks which SMS is a deposit to the card" width="240"> <img src="https://spirket.github.io/laravel-card-to-card/images/app-reading.webp" alt="The app shows the amount that it read in the SMS" width="240"></p>

One phone can serve several shops, also when they share a card. Connect each shop in the same way.

The command `card-to-card:phones` lists the phones, and `--revoke=1` cuts off a lost one.

