# What keeps the payments safe

What leaves the phone, what doesn't, and what happens with a forged SMS or a lost phone.

- The key that signs a phone's requests never leaves the phone. The site has only its public half.
- Of a deposit SMS, only the amount, time, and sender go to your site, with whether its balance is right, and the last four digits of the payer's card and their name if the SMS has them. No other SMS leaves an Android phone. [An iPhone](../iphone/index.md) sends the SMS of the bank that you choose, and the site doesn't keep their text.
- The app opens with a pattern, or with the fingerprint or face of the phone, and locks after a minute away. It guards only the app: whoever unlocks the phone can read the bank's SMS in the SMS app, so lock the phone too.
- The sender of an SMS can be forged. So a deposit whose balance doesn't follow from the SMS before it waits for a person. Set `review_above` to have large payments always wait, or [confirm in your application](../decide/index.md).
- When a phone is lost, cut it off at the site with the command `card-to-card:phones --revoke=1` or in your admin panel.

