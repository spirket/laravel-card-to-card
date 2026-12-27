<?php

// What is used for each setting that CardToCard::settingsUsing() doesn't give. Only `connection` and `tables` are
// read from here alone, because the migrations need them too.
return [
    // The name that the customer's JSON and the app have for this site. Null is the name of the application.
    'shop' => null,

    // The address of the shop's logo: a square picture, better with https.
    'logo' => '',

    // The page of your application where the customer pays, with {token} in it, such as
    // 'https://shop.example/pay/{token}'. It becomes the payment's redirectUrl. An application that shows the
    // payment in place, as in an SPA, needs none.
    'pay_url' => null,

    // Who confirms a deposit that has the amount of a payment. 'phone' confirms it by itself, and lets the shop do it
    // in the app. With 'application' the phone only reports: DepositMatched tells your application, which decides with
    // CardToCard::confirm() or CardToCard::reject().
    'confirm' => 'phone',

    // How many minutes the customer has to pay.
    'minutes' => 10,

    // For how many minutes no other payment gets the same amount. The minutes after the customer's time are for an SMS
    // that comes late.
    'reserve_minutes' => 15,

    // The most tomans that are added to an order to make its amount unique. The least is one toman.
    'max_extra' => 999,

    // Payments of this many tomans or more always wait for a person. Null or 0 confirms all of them.
    'review_above' => null,

    // Sends a deposit to a person when the balance in its SMS doesn't follow from the SMS before it. It catches
    // forged messages, and also the first deposit after a withdrawal that the bank sent no SMS for.
    'check_balance' => true,

    // After how many minutes without a word from the phone, the gateway stops taking payments.
    // Android lets the app speak about every 15 minutes, and less often when the phone sleeps.
    'phone_timeout' => 60,

    // The app reads the usual deposit messages by itself. For a bank whose message it can't read, add a regular
    // expression with the groups "amount" and, if the message has them, "balance", "account", "unit", "payerCard", and
    // "payerName". The app gets a change here by itself. Digits are Latin and without separators when it is tried, and
    // it works without delimiters: 'variz (?<amount>\\d+) (?<unit>rial|toman)'.
    'sms_patterns' => [],

    // The database connection of the tables. Null is the application's default.
    'connection' => null,

    // The names of the tables, for the package and its published migrations. On PostgreSQL a name can have a schema:
    // 'payments.card_to_card_deposits'.
    'tables' => [
        'payments' => 'card_to_card_payments',
        'deposits' => 'card_to_card_deposits',
        'cards' => 'card_to_card_cards',
        'devices' => 'card_to_card_devices',
        'amounts' => 'card_to_card_amounts',
        'options' => 'card_to_card_options',
    ],
];
