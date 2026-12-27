let link = null, ends = 0, total = 1, clock, poll;

/** How long ago a phone spoke. */
const ago = time => {
    const minutes = Math.floor(Math.max(0, Date.now() / 1000 - time) / 60);
    if (minutes < 1) return 'همین حالا';
    if (minutes < 60) return persian(minutes) + ' دقیقه پیش';
    return minutes < 1440 ? persian(Math.floor(minutes / 60)) + ' ساعت پیش' : persian(Math.floor(minutes / 1440)) + ' روز پیش';
};

async function show() {
    const { phones } = await ask('GET', '/phones');
    $('none').hidden = phones.length > 0;
    $('phones').replaceChildren(...phones.map(phone => make('li', '',
        make('span', phone.online ? 'dot on' : 'dot'),
        make('div', '',
            make('b', '', phone.name),
            make('p', 'small ' + (phone.online ? 'soft' : 'off'), (phone.online ? '' : 'در دسترس نیست، ') + 'آخرین تماس ' + ago(phone.last_seen_at))),
        button('قطع کن', 'cut', () => cut(phone)))));
}
const cut = phone => {
    if (!confirm(`«${phone.name}» دیگر پرداختی را تأیید نمی‌کند. قطع شود؟`)) return;
    attempt(async () => { await ask('DELETE', '/phones/' + phone.id); await show(); });
};

const only = id => ['list', 'link', 'over'].forEach(name => { $(name).hidden = name !== id; });
const finish = (title, text, button) => {
    clearInterval(clock); clearInterval(poll);
    link = null;
    $('qr').removeAttribute('src');
    $('open').removeAttribute('href');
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
        poll = setInterval(async () => {
            try {
                if ((await ask('GET', '/phones/' + fresh.phone)).connected && link === fresh) finish('گوشی وصل شد', 'بقیه کار در برنامه است: اجازه پیامک را بدهید و پیامک بانک هر کارت را انتخاب کنید.', 'دیدن گوشی‌ها');
            } catch { /* offline for a moment; the next one asks again */ }
        }, 3000);
    }).finally(() => { button.disabled = false; });
});
for (const id of ['back', 'again']) $(id).addEventListener('click', () => {
    clearInterval(clock); clearInterval(poll);
    link = null;
    only('list');
    attempt(show);
});
attempt(show);
