// The page where the customer pays. Set `base` to the path that you gave to the package's payment routes.
const base = '/card-to-card/payments/';
const url = base + location.pathname.split('/').filter(Boolean).pop();

const $ = id => document.getElementById(id);
const persian = text => String(text).replace(/\d/g, digit => '۰۱۲۳۴۵۶۷۸۹'[digit]).replace(/,/g, '٬');
const commas = number => String(number).replace(/\B(?=(\d{3})+$)/g, ',');
const inFours = number => number.match(/.{1,4}/g).join(' ');
let payment = null, ends = 0, over = false;

/** Makes an element. Text goes in as text, so a name can't bring HTML with it. */
function make(tag, className, ...children) {
    const element = document.createElement(tag);
    element.className = className;
    element.append(...children);
    return element;
}

async function copy(button, text) {
    try {
        await navigator.clipboard.writeText(text);
    } catch { // a page without HTTPS has no clipboard
        const field = document.createElement('textarea');
        field.value = text;
        document.body.append(field);
        field.select();
        document.execCommand('copy');
        field.remove();
    }
    button.classList.add('copied');
    $('copied').hidden = false;
    setTimeout(() => { button.classList.remove('copied'); $('copied').hidden = true; }, 2000);
}

/** A number that the customer needs, with its button. */
function line(className, title, tone, written, text, label) {
    const button = $('copy').cloneNode(true);
    button.removeAttribute('id');
    button.ariaLabel = label;
    button.addEventListener('click', () => copy(button, text));
    return make('div', 'row ' + className, make('div', '', make('p', 'small soft', title), make('span', 'digits ' + tone, persian(written))), button);
}

function cardLines(card, several) {
    const lines = [line('to', (several ? '' : 'به کارت ') + [card.holder, card.bank].filter(Boolean).join('، '), 'card', inFours(card.number), card.number, `کپی شماره کارت ${several ? card.bank : ''}`.trim())];
    if (card.account || card.sheba) {
        const more = make('details', '', make('summary', 'small', [card.account && 'شماره حساب', card.sheba && 'شبا'].filter(Boolean).join(' و ')));
        if (card.account) more.append(line('way', 'شماره حساب', 'number', card.account, card.account, 'کپی شماره حساب'));
        if (card.sheba) more.append(line('way', 'شبا', 'number', inFours(card.sheba), card.sheba, 'کپی شبا'),
            make('p', 'small soft', 'انتقال با شبا گاهی چند ساعت طول می‌کشد. بعد از آن، دکمه «واریز کردم، ولی تأیید نشد» را بزنید تا فروشنده بررسی کند.'));
        lines.push(more);
    }
    return lines;
}

/** What doesn't change while the customer pays. */
function start() {
    document.title = `پرداخت کارت به کارت، ${payment.shop}`;
    $('shop').textContent = payment.shop;
    $('logo').hidden = !payment.logo;
    if (payment.logo) $('logo').src = payment.logo;
    // The digits that differ from the order's amount make the payment known, so they are marked.
    const ordered = commas(payment.amount), written = commas(payment.payable);
    let same = 0;
    while (ordered.length === written.length && ordered[same] === written[same] && same < written.length) same++;
    $('amount').style.setProperty('--length', written.length);
    $('same').textContent = persian(written.slice(0, same));
    $('mark').textContent = persian(written.slice(same));
    $('tomans').textContent = persian(commas(payment.payable / 10));
    const several = payment.cards.length > 1;
    $('several').hidden = !several;
    $('cards').replaceChildren(...payment.cards.flatMap(card => cardLines(card, several)));
    $('done').href = $('leave').href = payment.back_url;
}

function draw() {
    if (!payment) return;
    const left = Math.max(0, Math.ceil((ends - Date.now()) / 1000)), ended = left === 0;
    const paid = payment.status === 'paid', review = payment.status === 'review';
    $('clock').textContent = persian(Math.floor(left / 60) + ':' + String(left % 60).padStart(2, '0'));
    $('clock').classList.toggle('last', left <= 120);
    $('track').classList.toggle('last', left <= 120);
    $('track').firstChild.style.width = 100 * left / (payment.expires_at - payment.started_at) + '%';
    $('time').hidden = $('track').hidden = $('paying').hidden = paid || review || ended;
    $('paid').hidden = !paid;
    document.querySelector('.slot').hidden = (ended || review) && !paid;
    $('claim').hidden = payment.claimed || paid || review;
    $('done').hidden = !paid;
    $('leave').hidden = paid;
    $('leave').textContent = payment.claimed || review || ended ? 'بازگشت به فروشگاه' : 'انصراف و بازگشت به فروشگاه';
    const [title, text] = paid ? ['', '']
        : review ? ['واریز شما رسید.', 'فروشنده آن را بررسی و تأیید می‌کند. این صفحه خودش به‌روز می‌شود.']
        : payment.claimed ? ['منتظر پیامک بانک هستیم.', 'اگر پیامک نرسد، فروشنده واریز شما را بررسی می‌کند. این صفحه خودش به‌روز می‌شود.']
        : ended ? ['زمان پرداخت تمام شد.', 'اگر واریز کرده‌اید، پول شما گم نشده است: دکمه پایین را بزنید تا فروشنده بررسی کند. اگر واریز نکرده‌اید، دیگر به این مبلغ واریز نکنید.']
        : ['بعد از واریز به همین صفحه برگردید.', 'واریز شما خودش پیدا می‌شود و این صفحه به‌روز می‌شود.'];
    const [head, rest] = $('message').children;
    if (head.textContent !== title) [head.textContent, rest.textContent] = [title, text];
    if (paid && !over) { over = true; setTimeout(() => location.replace(payment.back_url), 2000); }
}

async function ask(path = '', method = 'GET') {
    try {
        const answer = await fetch(url + path, { method, cache: 'no-store', headers: { Accept: 'application/json' } });
        if (answer.status === 404 && !payment) $('message').firstChild.textContent = 'این پرداخت پیدا نشد.';
        if (!answer.ok) return;
        const first = !payment;
        payment = await answer.json();
        ends = Date.now() + payment.seconds_left * 1000;
        if (first) start();
        draw();
    } catch { /* offline for a moment; the next try asks again */ }
}

async function poll() {
    if (payment?.status === 'paid') return;
    if (!document.hidden) await ask();
    setTimeout(poll, 4000);
}

$('copy').addEventListener('click', () => copy($('copy'), String(payment.payable)));
$('claim').addEventListener('click', () => ask('/claim', 'POST'));
document.addEventListener('visibilitychange', () => { if (!document.hidden && payment?.status !== 'paid') ask(); });
setInterval(draw, 1000);
poll();
