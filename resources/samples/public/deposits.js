const money = rials => persian(String(rials).replace(/\B(?=(\d{3})+$)/g, '٬')) + ' ریال';
const when = time => new Date(time * 1000).toLocaleString('fa-IR', { dateStyle: 'medium', timeStyle: 'short' });
let shown = '';

/** Who paid, or that the SMS doesn't say it. */
function payer(deposit) {
    const known = [deposit.payer_name, deposit.payer_card && 'کارت ' + persian(deposit.payer_card)].filter(Boolean);
    return known.length ? 'از ' + known.join('، ') : 'پیامک بانک نمی‌گوید چه کسی واریز کرده است';
}

function depositLine(deposit, payments) {
    const choice = make('select', '', ...(deposit.payment ? [] : [new Option('سفارشش را انتخاب کنید', '')]),
        ...payments.filter(one => one.cards.includes(deposit.card)).map(one => new Option(`${one.payment}، ${money(one.payable)}`, one.payment)));
    choice.ariaLabel = 'سفارش این واریز';
    choice.value = deposit.payment || '';
    const yes = button('تأیید', 'plain', () => decide(`/deposits/${deposit.id}/confirm`, { payment: choice.value },
        `${money(deposit.amount)} برای سفارش ${choice.value} تأیید شود؟ برگشت ندارد.`));
    const ready = () => { yes.disabled = !choice.value; };
    choice.addEventListener('change', ready);
    ready();
    return make('li', 'card',
        make('span', deposit.payment ? 'dot on' : 'dot'),
        make('div', '',
            make('b', '', money(deposit.amount)),
            make('p', 'small', when(deposit.received_at)),
            make('p', 'small soft', payer(deposit)),
            ...(deposit.balance_follows === false ? [make('p', 'small off', 'مانده این پیامک با پیامک قبلی نمی‌خواند. اول حساب بانک را ببینید.')] : []),
            choice),
        make('div', 'buttons', yes, button('رد', 'cut', () => decide(`/deposits/${deposit.id}/reject`, {}, 'این واریز برای هیچ سفارشی نیست؟'))));
}

const paymentLine = payment => make('li', 'card',
    make('span', payment.claimed ? 'dot on' : 'dot'),
    make('div', '',
        make('b', '', money(payment.payable)),
        make('p', 'small', 'سفارش ' + payment.payment),
        make('p', 'small soft', payment.claimed ? 'مشتری می‌گوید واریز کرده است' : 'شروع: ' + when(payment.started_at))),
    make('div', 'buttons', button('تأیید بدون پیامک', 'plain', () => decide(`/payments/${encodeURIComponent(payment.payment)}/confirm`, {},
        `آیا ${money(payment.payable)} را در حساب بانک دیدید؟ به رسید یا حرف مشتری تکیه نکنید.`))));

function decide(path, body, question) {
    if (!confirm(question)) return;
    attempt(async () => {
        const said = await ask('POST', path, body);
        $('said').textContent = said.message ? 'قبلاً درباره آن تصمیم گرفته شده بود.' : 'انجام شد.';
        await show();
    });
}

async function show() {
    const [{ deposits }, { payments }] = await Promise.all([ask('GET', '/deposits'), ask('GET', '/payments')]);
    const now = JSON.stringify([deposits, payments]);
    if (now === shown) return; // a choice that the manager is making stays
    shown = now;
    const found = new Set(deposits.map(deposit => deposit.payment));
    const waiting = payments.filter(payment => !found.has(payment.payment));
    $('none').hidden = deposits.length > 0;
    $('nobody').hidden = waiting.length > 0;
    $('deposits').replaceChildren(...deposits.map(deposit => depositLine(deposit, payments)));
    $('payments').replaceChildren(...waiting.map(paymentLine));
}

attempt(show);
setInterval(() => { if (!document.hidden) attempt(show); }, 10000);
