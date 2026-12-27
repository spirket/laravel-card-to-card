<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>پرداخت کارت به کارت، {{ $shop }}</title>
<style>
:root { --ink: #16302b; --soft: #5a706b; --line: #d5dfdc; --page: #eef3f1; --box: #fff; --main: #0b6b57; --on-main: #fff; --warn: #8a4b00; --warn-page: #fff3df }
@media (prefers-color-scheme: dark) { :root { --ink: #e6efec; --soft: #a3b7b1; --line: #2f4540; --page: #0f1a18; --box: #182723; --main: #5fd0b3; --on-main: #06251e; --warn: #ffcf8a; --warn-page: #33260f } }
* { box-sizing: border-box }
[hidden] { display: none !important }
body { margin: 0; background: var(--page); color: var(--ink); font: 16px/1.8 Vazirmatn, "Segoe UI", Tahoma, sans-serif }
main { max-width: 440px; margin: 0 auto; padding: 24px 16px 40px }
h1 { font-size: 20px; margin: 0 }
.shop { color: var(--soft); margin: 0 0 16px }
.box { background: var(--box); border: 1px solid var(--line); border-radius: 14px; padding: 16px; margin-bottom: 12px }
.label { color: var(--soft); font-size: 14px }
.row { display: flex; align-items: center; justify-content: space-between; gap: 12px }
.number { direction: ltr; unicode-bidi: isolate; font-variant-numeric: tabular-nums; font-weight: 700; font-size: 20px; white-space: nowrap }
.amount { font-size: 26px }
.note { background: var(--warn-page); color: var(--warn); border-radius: 10px; padding: 10px 12px; margin: 12px 0 0; font-size: 14px }
button, .button { font: inherit; border-radius: 10px; border: 1px solid var(--main); color: var(--main); background: none; padding: 8px 14px; min-height: 44px; cursor: pointer; white-space: nowrap; text-decoration: none }
.big { display: block; width: 100%; text-align: center; background: var(--main); color: var(--on-main); font-weight: 700; padding: 12px }
.back { display: block; text-align: center; color: var(--soft); padding: 14px }
:focus-visible { outline: 3px solid var(--main); outline-offset: 2px }
</style>
</head>
<body>
<main>
<h1>پرداخت کارت به کارت</h1>
<p class="shop">{{ $shop }}</p>

<div id="paying">
<div class="box">
<div class="label">دقیقاً این مبلغ را واریز کنید</div>
<div class="row"><span><span class="number amount">{{ number_format($rials) }}</span> ریال</span><button type="button" data-copy="{{ $rials }}">کپی</button></div>
<div class="row"><span class="label"><span class="number" style="font-size:16px">{{ number_format(intdiv($rials, 10)) }}</span> تومان</span></div>
<p class="note">مبلغ را گرد نکنید. پرداخت شما از روی همین عدد شناخته می‌شود.</p>
</div>

<div class="box">
<div class="label">به این کارت@if ($card->bank !== '')، {{ $card->bank }}@endif</div>
<div class="row"><span class="number">{{ $card->grouped() }}</span><button type="button" data-copy="{{ $card->number }}">کپی</button></div>
<div>به نام {{ $card->holder }}</div>
</div>

<div class="box" role="timer"><div class="row"><span class="label">زمان باقی‌مانده</span><span class="number" id="clock"></span></div></div>
<button type="button" class="big" id="claim">واریز کردم</button>
</div>

<div class="box" id="message" role="status" hidden></div>
<a class="button big" id="done" href="{{ $back }}" hidden>بازگشت به فروشگاه</a>
<a class="back" id="leave" href="{{ $back }}">انصراف و بازگشت به فروشگاه</a>
</main>

<script>
(() => {
    const $ = id => document.getElementById(id);
    const urls = @json(['status' => $statusUrl, 'claim' => $claimUrl]);
    let state = @json($state), ends = 0, over = false;

    const show = next => {
        state = next;
        ends = Date.now() + state.seconds_left * 1000;
        draw();
    };
    const draw = () => {
        const left = Math.max(0, Math.ceil((ends - Date.now()) / 1000));
        $('clock').textContent = Math.floor(left / 60) + ':' + String(left % 60).padStart(2, '0');
        const waiting = state.claimed || left === 0;
        $('paying').hidden = state.paid || left === 0;
        $('claim').hidden = state.claimed;
        $('message').hidden = !state.paid && !waiting;
        $('done').hidden = !state.paid;
        $('leave').hidden = state.paid;
        $('leave').textContent = waiting ? 'بازگشت به فروشگاه' : 'انصراف و بازگشت به فروشگاه';
        const text = state.paid ? 'پرداخت شما رسید. در حال بازگشت به فروشگاه…'
            : state.claimed ? 'منتظر پیامک بانک هستیم. معمولاً کمتر از یک دقیقه طول می‌کشد. این صفحه خودش به‌روز می‌شود.'
            : 'زمان پرداخت تمام شد. اگر واریز کرده‌اید، پول شما گم نشده است: «واریز کردم» را بزنید تا فروشنده بررسی کند. اگر واریز نکرده‌اید، دیگر به این مبلغ واریز نکنید.';
        if ($('message').textContent !== text) $('message').textContent = text;
        if (left === 0 && !state.claimed && !state.paid) { $('claim').hidden = false; $('message').after($('claim')); }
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
        button.textContent = 'کپی شد';
        setTimeout(() => { button.textContent = 'کپی'; }, 2000);
    }));
    show(state);
    setInterval(draw, 1000);
    setTimeout(poll, 4000);
})();
</script>
</body>
</html>
