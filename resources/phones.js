// The script of the phones page, which the views of the three languages share. The view sets `page` before it.
(() => {
    const $ = id => document.getElementById(id), { base, token } = page;
    let link = null, ends = 0, total = 1, clock, poll;

    const ask = async (method, path = '', body) => {
        const answer = await fetch(base + path, {
            method, body: body && JSON.stringify(body), cache: 'no-store',
            headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
        });
        if (!answer.ok) throw new Error(answer.status);
        return answer.json();
    };
    const only = id => ['list', 'link', 'over'].forEach(name => { $(name).hidden = name !== id; });
    const attempt = async work => {
        $('error').textContent = '';
        try { await work(); } catch { $('error').textContent = 'انجام نشد. صفحه را تازه کنید و دوباره امتحان کنید.'; }
    };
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
        $('clock').textContent = (Math.floor(left / 60) + ':' + String(left % 60).padStart(2, '0')).replace(/\d/g, digit => '۰۱۲۳۴۵۶۷۸۹'[digit]);
        for (const id of ['clock', 'track']) $(id).classList.toggle('last', left <= 120);
        $('track').firstChild.style.width = 100 * left / total + '%';
        if (left === 0) finish('این کد دیگر کار نمی‌کند', 'هر کد ۱۰ دقیقه اعتبار دارد.', 'کد تازه');
    };

    $('add').addEventListener('submit', event => {
        event.preventDefault();
        const button = event.target.querySelector('button');
        button.disabled = true;
        attempt(async () => {
            const made = link = await ask('POST', '', { name: $('name').value });
            $('qr').src = made.qr;
            $('open').href = made.url;
            $('address').textContent = made.address;
            $('code').textContent = made.code;
            total = 600;
            ends = Date.now() + total * 1000;
            only('link');
            draw();
            clock = setInterval(draw, 1000);
            poll = setInterval(async () => {
                try {
                    if ((await ask('GET', '/' + made.phone)).connected && link === made) finish('گوشی وصل شد', 'بقیه کار در برنامه است: اجازه پیامک را بدهید و پیامک بانک هر کارت را انتخاب کنید.', 'دیدن گوشی‌ها');
                } catch { /* offline for a moment; the next one asks again */ }
            }, 3000);
        }).finally(() => { button.disabled = false; });
    });
    for (const id of ['back', 'again']) $(id).addEventListener('click', () => location.reload());
    document.querySelectorAll('[data-cut]').forEach(button => button.addEventListener('click', () => {
        if (!confirm(`«${button.dataset.name}» دیگر پرداختی را تأیید نمی‌کند. قطع شود؟`)) return;
        attempt(async () => { await ask('DELETE', '/' + button.dataset.cut); location.reload(); });
    }));
})();
