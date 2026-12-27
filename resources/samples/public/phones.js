let link = null, ends = 0, total = 1, clock, poll;

/** How long ago a phone spoke. */
const ago = time => {
    const minutes = Math.floor(Math.max(0, Date.now() / 1000 - time) / 60);
    if (minutes < 1) return 'همین حالا';
    if (minutes < 60) return persian(minutes) + ' دقیقه پیش';
    return minutes < 1440 ? persian(Math.floor(minutes / 60)) + ' ساعت پیش' : persian(Math.floor(minutes / 1440)) + ' روز پیش';
};

/** What the last message of an iPhone was, when that says something is wrong. */
const troubles = {
    unreadable: 'مبلغ آخرین پیامک خوانده نشد',
    other: 'آخرین پیامک دربارهٔ واریز یا برداشت نبود',
    another_account: 'آخرین پیامک برای حساب دیگری بود',
};

/** An iPhone speaks only when an SMS comes, so its silence says nothing. */
const state = phone => phone.iphone
    ? 'آخرین پیام ' + ago(phone.last_seen_at) + (troubles[phone.last_sms] ? '، ' + troubles[phone.last_sms] : '')
    : (phone.online ? '' : 'در دسترس نیست، ') + 'آخرین تماس ' + ago(phone.last_seen_at);

async function show() {
    const [{ phones }, { cards }] = await Promise.all([ask('GET', '/phones'), ask('GET', '/cards')]);
    $('with-iphone').hidden = cards.length === 0;
    $('card').replaceChildren(...cards.map(card => new Option(`${card.bank || card.holder} ${persian(card.number.slice(-4))}`, card.id)));
    $('none').hidden = phones.length > 0;
    $('phones').replaceChildren(...phones.map(phone => make('li', '',
        make('span', phone.online ? 'dot on' : 'dot'),
        make('div', '',
            make('b', '', phone.name),
            make('p', 'small ' + (phone.online && phone.last_sms !== 'unreadable' ? 'soft' : 'off'), state(phone))),
        button('قطع کن', 'cut', () => cut(phone)))));
}
const cut = phone => {
    if (!confirm(`«${phone.name}» دیگر پرداختی را تأیید نمی‌کند. قطع شود؟`)) return;
    attempt(async () => { await ask('DELETE', '/phones/' + phone.id); await show(); });
};

const only = id => ['list', 'link', 'iphone', 'over'].forEach(name => { $(name).hidden = name !== id; });
const finish = (title, text, button) => {
    clearInterval(clock); clearInterval(poll);
    link = null;
    $('qr').removeAttribute('src');
    $('open').removeAttribute('href');
    $('key').textContent = '';
    $('over-title').textContent = title;
    $('over-text').textContent = text;
    $('again').textContent = button;
    only('over');
    $('again').focus();
};
const draw = () => {
    const left = Math.max(0, Math.ceil((ends - Date.now()) / 1000));
    $('clock').textContent = persian(Math.floor(left / 60) + ':' + String(left % 60).padStart(2, '0'));
    for (const id of ['clock', 'track']) $(id).classList.toggle('last', left <= 120);
    $('track').firstChild.style.width = 100 * left / total + '%';
    if (left === 0) finish('این کد دیگر کار نمی‌کند', 'هر کد ۱۰ دقیقه اعتبار دارد.', 'کد تازه');
};

/** Asks until the phone has spoken for the first time. */
const wait = (fresh, title, text) => {
    poll = setInterval(async () => {
        try {
            if ((await ask('GET', '/phones/' + fresh.phone)).connected && link === fresh) finish(title, text, 'دیدن گوشی‌ها');
        } catch { /* offline for a moment; the next one asks again */ }
    }, 3000);
};

$('add').addEventListener('submit', event => {
    event.preventDefault();
    const button = event.target.querySelector('button');
    button.disabled = true;
    attempt(async () => {
        const fresh = link = await ask('POST', '/phones', { name: $('name').value });
        $('qr').src = fresh.qr;
        $('open').href = fresh.url;
        $('address').textContent = fresh.address;
        $('code').textContent = fresh.code;
        total = 600;
        ends = Date.now() + total * 1000;
        only('link');
        draw();
        clock = setInterval(draw, 1000);
        wait(fresh, 'گوشی وصل شد', 'بقیه کار در برنامه است: اجازه پیامک را بدهید و پیامک بانک هر کارت را انتخاب کنید.');
    }).finally(() => { button.disabled = false; });
});
$('add-iphone').addEventListener('submit', event => {
    event.preventDefault();
    const button = event.target.querySelector('button');
    button.disabled = true;
    attempt(async () => {
        const fresh = link = await ask('POST', '/iphones', { name: $('iphone-name').value, card: $('card').value });
        if (!fresh.key) throw new Error(fresh.message);
        $('iphone-address').textContent = fresh.address;
        $('key').textContent = fresh.key;
        only('iphone');
        wait(fresh, 'آیفون وصل شد', 'از این پس پیامک‌های بانک را به سایت می‌فرستد. با اولین واریز، در فهرست گوشی‌ها ببینید که پیامک خوانده شده است.');
    }).finally(() => { button.disabled = false; });
});
for (const button of document.querySelectorAll('[data-copy]')) button.addEventListener('click', async () => {
    const text = $(button.dataset.copy), label = button.textContent;
    try {
        await navigator.clipboard.writeText(text.textContent);
        button.textContent = 'کپی شد';
        setTimeout(() => { button.textContent = label; }, 2000);
    } catch { getSelection().selectAllChildren(text); } // without HTTPS a page can't copy
});
for (const id of ['back', 'iphone-back', 'again']) $(id).addEventListener('click', () => {
    clearInterval(clock); clearInterval(poll);
    link = null;
    $('key').textContent = '';
    only('list');
    attempt(show);
});
attempt(show);
