# What keeps the payments safe

What leaves the phone, what doesn't, and what happens with a forged SMS or a lost phone.

- The key that signs a phone's requests never leaves the phone. The site has only its public half.
- Only the amount, time, and sender of a deposit SMS go to your site, with whether its balance is right. No other SMS leaves the phone.
- The app opens with a pattern, or with the fingerprint or face of the phone, and locks after a minute away. It guards only the app: whoever unlocks the phone can read the bank's SMS in the SMS app, so lock the phone too.
- The sender of an SMS can be forged. So a deposit whose balance doesn't follow from the SMS before it waits for a person. Set `CARD_TO_CARD_REVIEW_ABOVE` to have large payments always wait.
- When a phone is lost, cut it off at the site with the command `card-to-card:phones --revoke=1` or in your admin panel.

