# Changelog

## Unreleased

- The payment page shows every card whose phone is connected, each with a copy button. An amount is now for one payment on all the cards. Run `php artisan migrate` after the update.
- A new look for the payment page and the app, with a bar for the time that is left.
- The app asks the site for news every 20 seconds while it is open, and any waiting payment can be confirmed by hand.

## 0.1.0

The first version, for trying out: the gateway `card-to-card` for laravel-pardakht, its payment page, and the Android app that confirms payments from the bank's deposit SMS. It hasn't been used yet with a real bank SMS on a real phone.
