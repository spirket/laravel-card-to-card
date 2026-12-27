// The script of the payment page, which the views of the three languages share. The view sets `page` before it.
(() => {
    const $ = id => document.getElementById(id);
    const { urls, total } = page;
    let state = page.state, ends = 0, over = false;

    const show = next => {
        state = next;
        ends = Date.now() + state.seconds_left * 1000;
        draw();
    };
    const draw = () => {
        const left = Math.max(0, Math.ceil((ends - Date.now()) / 1000)), ended = left === 0;
        $('clock').textContent = (Math.floor(left / 60) + ':' + String(left % 60).padStart(2, '0')).replace(/\d/g, digit => '۰۱۲۳۴۵۶۷۸۹'[digit]);
        $('clock').classList.toggle('last', left <= 120);
        $('track').classList.toggle('last', left <= 120);
        $('track').firstChild.style.width = 100 * left / total + '%';
        $('time').hidden = $('track').hidden = state.paid || ended;
        $('paying').hidden = state.paid || ended;
        $('paid').hidden = !state.paid;
        document.querySelector('.slot').hidden = ended && !state.paid;
        $('claim').hidden = state.claimed || state.paid;
        $('done').hidden = !state.paid;
        $('leave').hidden = state.paid;
        $('leave').textContent = state.claimed || ended ? 'بازگشت به فروشگاه' : 'انصراف و بازگشت به فروشگاه';
        const [title, text] = state.paid ? ['', '']
            : state.claimed ? ['منتظر پیامک بانک هستیم.', 'اگر پیامک نرسد، فروشنده واریز شما را بررسی می‌کند. این صفحه خودش به‌روز می‌شود.']
            : ended ? ['زمان پرداخت تمام شد.', 'اگر واریز کرده‌اید، پول شما گم نشده است: دکمه پایین را بزنید تا فروشنده بررسی کند. اگر واریز نکرده‌اید، دیگر به این مبلغ واریز نکنید.']
            : ['بعد از واریز به همین صفحه برگردید.', 'پرداخت شما خودکار تأیید می‌شود، معمولاً کمتر از یک دقیقه بعد.'];
        const [head, rest] = $('message').children;
        if (head.textContent !== title) [head.textContent, rest.textContent] = [title, text];
        if (state.paid && !over) { over = true; setTimeout(() => location.replace($('done').href), 2000); }
    };
    const ask = async (url, method) => {
        try {
            const answer = await fetch(url, { method, headers: { Accept: 'application/json' } });
            if (answer.ok) show(await answer.json());
        } catch { /* offline for a moment; the next try asks again */ }
    };
    const poll = async () => {
        if (state.paid) return;
        if (!document.hidden) await ask(urls.status, 'GET');
        setTimeout(poll, 4000);
    };

    $('claim').addEventListener('click', () => ask(urls.claim, 'POST'));
    document.addEventListener('visibilitychange', () => { if (!document.hidden && !state.paid) ask(urls.status, 'GET'); });
    document.querySelectorAll('[data-copy]').forEach(button => button.addEventListener('click', async () => {
        try {
            await navigator.clipboard.writeText(button.dataset.copy);
        } catch { // a page without HTTPS has no clipboard
            const field = document.createElement('textarea');
            field.value = button.dataset.copy;
            document.body.append(field);
            field.select();
            document.execCommand('copy');
            field.remove();
        }
        button.classList.add('copied');
        $('copied').hidden = false;
        setTimeout(() => { button.classList.remove('copied'); $('copied').hidden = true; }, 2000);
    }));
    show(state);
    setInterval(draw, 1000);
    setTimeout(poll, 4000);
})();
