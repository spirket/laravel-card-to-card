const fields = ['number', 'holder', 'bank', 'account', 'sheba'];
const wrong = {
    number: 'شماره کارت درست نیست. رقم‌های آن را دوباره ببینید.',
    holder: 'نام صاحب کارت را بنویسید.',
    bank: 'نام بانک خیلی بلند است.',
    account: 'شماره حساب فقط رقم دارد و بین رقم‌ها نقطه یا خط تیره.',
    sheba: 'شبا درست نیست. رقم‌های آن را دوباره ببینید.',
};
// By the first six digits of a card. The manager can write another name.
const banks = {
    603799: 'ملی', 589210: 'سپه', 627648: 'توسعه صادرات', 627961: 'صنعت و معدن', 603770: 'کشاورزی', 639217: 'کشاورزی', 628023: 'مسکن',
    627760: 'پست بانک', 502908: 'توسعه تعاون', 627412: 'اقتصاد نوین', 622106: 'پارسیان', 502229: 'پاسارگاد', 639347: 'پاسارگاد',
    627488: 'کارآفرین', 621986: 'سامان', 639346: 'سینا', 639607: 'سرمایه', 502806: 'شهر', 504706: 'شهر', 502938: 'دی', 603769: 'صادرات',
    610433: 'ملت', 991975: 'ملت', 627353: 'تجارت', 585983: 'تجارت', 589463: 'رفاه', 505785: 'ایران زمین', 505416: 'گردشگری',
    606373: 'مهر ایران', 504172: 'رسالت',
};
const phones = {
    online: ['soft', 'مشتری‌ها آن را می‌بینند'],
    away: ['off', 'گوشی‌اش در دسترس نیست، پس مشتری‌ها آن را نمی‌بینند'],
    none: ['off', 'پیامک بانکش را در برنامه انتخاب کنید تا مشتری‌ها آن را ببینند'],
};
let changing = null, guessed = '';

const digits = text => text.replace(/[۰-۹]/g, digit => '۰۱۲۳۴۵۶۷۸۹'.indexOf(digit)).replace(/[٠-٩]/g, digit => '٠١٢٣٤٥٦٧٨٩'.indexOf(digit)).replace(/\D/g, '');

async function show() {
    const { cards } = await ask('GET', '/cards');
    $('none').hidden = cards.length > 0;
    $('cards').replaceChildren(...cards.map(card => {
        const [tone, text] = phones[card.phone];
        return make('li', 'card',
            make('span', card.phone === 'online' ? 'dot on' : 'dot'),
            make('div', '',
                make('b', 'digits', persian(card.number.match(/.{4}/g).join(' '))),
                make('p', 'small', [card.holder, card.bank].filter(Boolean).join('، ')),
                make('p', 'small ' + tone, text)),
            make('div', 'buttons', button('ویرایش', 'plain', () => change(card)), button('بردار', 'cut', () => remove(card))));
    }));
}

const blame = (field, text = '') => {
    for (const name of fields) {
        $(name + '-wrong').textContent = name === field ? text : '';
        $(name).ariaInvalid = name === field ? 'true' : null;
    }
    if (!field) return;
    if (field === 'account' || field === 'sheba') $('more').open = true;
    $(field).focus();
};
const write = card => {
    changing = card;
    guessed = '';
    for (const name of fields) $(name).value = card ? card[name] : '';
    blame();
    $('error').textContent = '';
    $('number').disabled = !!card;
    $('more').open = !!card && card.account + card.sheba !== '';
    $('title').textContent = card ? 'ویرایش کارت' : 'کارت تازه';
    $('save').textContent = card ? 'ذخیره' : 'افزودن کارت';
    $('cancel').hidden = $('fixed').hidden = !card;
};
const change = card => {
    write(card);
    $('card').scrollIntoView({ block: 'nearest' });
    $('holder').focus();
};
const remove = card => {
    if (!confirm(`کارت ${card.bank} ${persian(card.number.slice(-4))} دیگر به مشتری‌ها نشان داده نمی‌شود. برداشته شود؟`)) return;
    attempt(async () => {
        await ask('DELETE', '/cards/' + card.id);
        if (changing) write(null);
        $('said').textContent = 'کارت برداشته شد.';
        await show();
    });
};

$('number').addEventListener('input', () => {
    const bank = banks[digits($('number').value).slice(0, 6)] || '';
    if ($('bank').value === guessed) $('bank').value = guessed = bank;
});
$('card').addEventListener('submit', event => {
    event.preventDefault();
    blame();
    if (!$('holder').value.trim()) return blame('holder', wrong.holder);
    $('save').disabled = true;
    attempt(async () => {
        const body = Object.fromEntries(fields.map(name => [name, $(name).value]));
        const said = changing ? await ask('PUT', '/cards/' + changing.id, body) : await ask('POST', '/cards', body);
        if (said.field) return blame(said.field, said.taken ? 'این کارت در فهرست هست.' : wrong[said.field]);
        $('said').textContent = changing ? 'ذخیره شد.' : said.phone === 'online' ? 'کارت اضافه شد. مشتری‌ها از همین حالا آن را می‌بینند.'
            : 'کارت اضافه شد. برنامه را روی گوشی باز کنید و پیامک بانک این کارت را انتخاب کنید تا مشتری‌ها کارت را ببینند.';
        write(null);
        await show();
    }).finally(() => { $('save').disabled = false; });
});
$('cancel').addEventListener('click', () => write(null));
attempt(show);
