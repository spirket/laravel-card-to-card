# Upgrade Laravel Card to Card

Review Laravel Card to Card migrations, phone setup and configuration changes before updating your store.

The [changelog](https://github.com/spirket/laravel-card-to-card/blob/main/CHANGELOG.md) has every change. These versions need a change in your application:

## Upgrading to 0.8

- **Migrations:** [publish the migrations](../install/#tables) again and run them. The package needs the new migration, which adds two columns to the table of the phones.
- **Sample pages:** if you use the sample page of the phones, copy `phones`, `phones.js`, and `style.css` again to get the steps for the iPhone.

If you upgrade from a version before 0.7.2, the same command also copies the migration that adds two indexes to the table of the payments. While it runs on PostgreSQL, no payment can start or be confirmed, which took 11 seconds with 5 million payments in one measurement. In a large shop, run it at a quiet hour.

## Upgrading to 0.7

1. [Publish the migrations](../install/#tables) and run them. They keep their old names, so your tables stay, and only the new columns are added.
2. Add [the routes](../install/#routes) of the phone and the customer. With the prefix `card-to-card`, or your old `CARD_TO_CARD_PATH`, the connected phones stay connected.
3. Move your `CARD_TO_CARD_…` variables to the [configuration](../settings/index.md), because the package no longer reads them. In PHP, publish the configuration file again if you have a copy.
4. Show the payment on your own page, or publish the [sample pages](../panel/#samples), and set `pay_url` to the address of the page.
5. In Rust, use `CardToCardServiceProvider::new()`, and `routes::<User>` with your own user.

## Upgrading to 0.6

1. Move the cards from `.env` or the settings to [a seeder](../install/#cards). Run the migrations, and then the seeder. The cards that a manager added in 0.5.0 stay.
2. In the app, remove the shop, connect it again, and choose the bank's SMS of each card, because the cards have new IDs. Do this when no payment is open, or confirm that payment by hand.
3. Replace the manager's pages of the package, such as `Phones::routes()` and `Cards::routes()`, with the [JSON API](../panel/#api).

