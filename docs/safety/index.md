# Security of the payments and the phones

What leaves the phone, what the site stores, and what to do about a forged SMS or a lost phone.

- **Keys:** the key that signs the requests of an Android phone never leaves the phone. The site stores only the public key. For an iPhone, the site stores only the hash of its key.
- **Messages:** from a deposit SMS, the app sends only the amount, the time, the sender, whether the balance matches, and the payer's name and last four card digits if the SMS has them. No other SMS leaves an Android phone. [An iPhone](../iphone/index.md) sends the SMS of the bank that you choose, and the site doesn't store their text.
- **App lock:** the app opens with a pattern, or with the phone's fingerprint or face, and locks one minute after you leave it. It protects only the app. The bank's SMS are also in the phone's SMS app, so lock the phone too.
- **Forged messages:** the sender of an SMS can be forged. For this reason, a deposit whose balance doesn't match the previous SMS waits for you. To review large payments every time, set `review_above`, or [confirm in your application](../decide/index.md).
- **Lost phones:** disconnect a lost phone with `card-to-card:phones --revoke=1`, or in your admin panel.

