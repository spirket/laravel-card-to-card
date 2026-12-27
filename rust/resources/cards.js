// The script of the cards page, which the views of the three languages share. The view sets `page` before it.
(() => {
    const $ = id => document.getElementById(id), { base, token, cards } = page;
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
    let changing = null, guessed = '';

    const digits = text => text.replace(/[۰-۹]/g, digit => '۰۱۲۳۴۵۶۷۸۹'.indexOf(digit)).replace(/[٠-٩]/g, digit => '٠١٢٣٤٥٦٧٨٩'.indexOf(digit)).replace(/\D/g, '');
    const ask = async (method, path = '', body) => {
        const answer = await fetch(base + path, {
            method, body: body && JSON.stringify(body), cache: 'no-store',
            headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
        });
        const said = await answer.json().catch(() => ({}));
        if (!answer.ok && !(answer.status === 422 && said.field in wrong)) throw new Error(answer.status);
        return said;
    };
    const attempt = async work => {
        $('error').textContent = '';
        try { await work(); } catch { $('error').textContent = 'انجام نشد. صفحه را تازه کنید و دوباره امتحان کنید.'; }
    };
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
            const said = changing ? await ask('PUT', '/' + changing.id, body) : await ask('POST', '', body);
            if (said.field) return blame(said.field, said.taken ? 'این کارت در فهرست هست.' : wrong[said.field]);
            if (changing) return location.reload();
            $('added-text').textContent = said.phone === 'online' ? 'مشتری‌ها از همین حالا آن را می‌بینند.'
                : 'برنامه را روی گوشی باز کنید و پیامک بانک این کارت را انتخاب کنید. تا آن وقت مشتری‌ها کارت را نمی‌بینند.';
            $('list').hidden = true;
            $('added').hidden = false;
            $('again').focus();
        }).finally(() => { $('save').disabled = false; });
    });
    $('cancel').addEventListener('click', () => write(null));
    $('again').addEventListener('click', () => location.reload());
    const of = button => cards.find(card => card.id === button.closest('li').dataset.card);
    document.querySelectorAll('[data-change]').forEach(button => button.addEventListener('click', () => {
        write(of(button));
        $('card').scrollIntoView({ block: 'nearest' });
        $('holder').focus();
    }));
    document.querySelectorAll('[data-remove]').forEach(button => button.addEventListener('click', () => {
        const card = of(button);
        if (!confirm(`کارت ${card.bank} ${card.number.slice(-4)} دیگر به مشتری‌ها نشان داده نمی‌شود. برداشته شود؟`)) return;
        attempt(async () => { await ask('DELETE', '/' + card.id); location.reload(); });
    }));
})();
