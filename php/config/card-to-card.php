<?php

// The cards in .env: CARD_TO_CARD_CARD and the others for the first, and the same names with _2 for the second, up to _20.
$cards = [];
foreach (range(1, 20) as $i) {
    $end = $i === 1 ? '' : "_$i";
    if ($i === 1 || env("CARD_TO_CARD_CARD$end")) {
        $cards[$i === 1 ? 'main' : "card-$i"] = [
            'number' => env("CARD_TO_CARD_CARD$end"),
            'holder' => env("CARD_TO_CARD_HOLDER$end"),
            'bank' => env("CARD_TO_CARD_BANK$end", ''),
            // The number and the Sheba (IBAN) of the card's account, for customers who would rather transfer to it.
            'account' => env("CARD_TO_CARD_ACCOUNT$end", ''),
            'sheba' => env("CARD_TO_CARD_SHEBA$end", ''),
        ];
    }
}

return [
    // The cards that customers pay to, by a short name that never changes. A card without a number is off.
    // With several cards, the customer chooses among those whose phone is connected.
    'cards' => $cards,

    // The name that the app shows for this site.
    'shop' => env('CARD_TO_CARD_SHOP', env('APP_NAME', 'Laravel')),

    // The address of the shop's logo, for the payment page and the app: a square picture, better with https.
    'logo' => env('CARD_TO_CARD_LOGO', ''),

    // How many minutes the customer has to pay.
    'minutes' => env('CARD_TO_CARD_MINUTES', 10),

    // For how many minutes no other payment gets the same amount. A deposit in this time is
    // confirmed by itself, so the minutes after the customer's time are for an SMS that comes late.
    'reserve_minutes' => env('CARD_TO_CARD_RESERVE_MINUTES', 15),

    // The most tomans that are added to an order to make its amount unique. The least is one toman.
    'max_extra' => env('CARD_TO_CARD_MAX_EXTRA', 999),

    // Payments of this many tomans or more always wait for a person. Null confirms all of them.
    'review_above' => env('CARD_TO_CARD_REVIEW_ABOVE'),

    // Sends a deposit to a person when the balance in its SMS doesn't follow from the SMS before it. It catches
    // forged messages, and also the first deposit after a withdrawal that the bank sent no SMS for.
    'check_balance' => env('CARD_TO_CARD_CHECK_BALANCE', true),

    // After how many minutes without a word from the phone, the gateway stops taking payments.
    // Android lets the app speak about every 15 minutes, and less often when the phone sleeps.
    'phone_timeout' => env('CARD_TO_CARD_PHONE_TIMEOUT', 60),

    // The app reads the usual deposit messages by itself. For a bank whose message it can't read, add a regular
    // expression with the groups "amount" and, if the message has them, "balance", "account", and "unit". The app
    // gets a change here by itself. Digits are Latin and without separators when it is tried, and it works without
    // delimiters: 'variz (?<amount>\\d+) (?<unit>rial|toman)'.
    'sms_patterns' => [],

    // Where a manager downloads the app. The page that connects phones links to it. Leave it empty for no link.
    'app_url' => env('CARD_TO_CARD_APP_URL', 'https://spirket.github.io/laravel-card-to-card/fa/app/'),

    // Where the payment page and the app's requests are.
    'path' => env('CARD_TO_CARD_PATH', 'card-to-card'),
];
