@php
    $persian = static fn (string $text): string => strtr($text, array_combine(range('0', '9'), ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹']) + [',' => '٬']);
    $amount = number_format($rials);
    $copy = '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V6a2 2 0 0 1 2-2h8"/></svg><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>';
@endphp
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#0a0b0d">
<title>پرداخت کارت به کارت، {{ $shop }}</title>
<style>
@font-face { font-family: Lalezar; src: url("{{ route('card-to-card.font', 'lalezar') }}"); font-display: swap }
@font-face { font-family: Vazirmatn; src: url("{{ route('card-to-card.font', 'vazirmatn') }}"); font-weight: 100 900; font-display: swap }
/* To change the colours, publish this view. */
:root { color-scheme: dark; --night: #0a0b0d; --line: #2c3037; --edge: #666d79; --soft: #a4a9b2; --cream: #f6e3c5; --lamp: #ff9d45; --paper: #fffaf0; --ink: #1a1713; --ink-soft: #6d6252; --mark: #b34a00 }
* { box-sizing: border-box }
[hidden] { display: none !important }
body { margin: 0; background: var(--night); color: var(--cream); font: 16px/1.7 Vazirmatn, "Segoe UI", Tahoma, sans-serif }
main { max-width: 430px; min-height: 100vh; min-height: 100svh; margin: 0 auto; padding: 16px 20px 24px; display: flex; flex-direction: column }
p { margin: 0 }
.row { display: flex; align-items: center; justify-content: space-between; gap: 12px }
h1 { font-size: 18px; line-height: 1.5; margin: 0; overflow-wrap: anywhere }
.shop { display: flex; align-items: center; gap: 12px; min-width: 0 }
.shop img { flex: none; border-radius: 4px; object-fit: cover; background: var(--cream) }
#time { flex: none }
.soft { color: var(--soft) }
.small { font-size: 14px }
.big { font-family: Lalezar, Vazirmatn, Tahoma, sans-serif; font-weight: 400; line-height: 1.15 }
.digits { direction: ltr; unicode-bidi: isolate; white-space: nowrap }
#clock { font-size: 30px }
.track { height: 4px; margin-top: 10px; border-radius: 2px; background: var(--line); overflow: hidden }
.track i { display: block; height: 100%; border-radius: 2px; background: var(--cream) }
#clock.last { color: var(--lamp) }
.track.last i { background: var(--lamp) }
.to + .to { margin-top: 14px }

/* The receipt comes out of a slot. */
.slot { height: 14px; margin: 16px -6px 0; border-radius: 8px; background: #000; box-shadow: inset 0 0 0 1.5px var(--line) }
.slip { position: relative; margin: -7px 8px 0; padding: 26px 20px 30px; background: linear-gradient(#cbbb9d, var(--paper) 14px); color: var(--ink);
    --tooth: 14px; mask: conic-gradient(from -45deg at bottom, #0000, #000 1deg 89deg, #0000 90deg) bottom / var(--tooth) 7px repeat-x, linear-gradient(#000 0 0) top / 100% calc(100% - 6.5px) no-repeat }
.slip .soft { color: var(--ink-soft) }
/* As large as fits beside the button, by how many characters it has. */
.amount { font-size: clamp(24px, (100vw - 176px) / (var(--length) * .52), 52px) }
.mark { color: var(--mark); text-decoration: underline 4px; text-underline-offset: 12px; text-decoration-skip-ink: none }
.keep { color: var(--mark); font-weight: 700; font-size: 14px; margin-top: 6px; text-wrap: balance }
.unit { font-weight: 700; margin-inline-start: 8px }
.card { font-weight: 700; font-size: min(19px, 5vw) }
hr { border: 0; border-top: 2px dashed #cdbd9f; margin: 16px 0 14px }
.copy { flex: none; width: 48px; height: 48px; padding: 0; display: grid; place-items: center; border: 0; border-radius: 10px; background: var(--ink); color: var(--paper); cursor: pointer }
svg { width: 24px; height: 24px; fill: none; stroke: currentColor; stroke-width: 1.8; stroke-linecap: round; stroke-linejoin: round; grid-area: 1 / 1 }
.copy svg + svg, .copy.copied svg:first-child { display: none }
.copy.copied svg + svg { display: block }

.after { margin: 20px 8px 0; text-wrap: pretty }
.after b { display: block }
.done { text-align: center; padding-block: 44px 48px }
.done svg { width: 64px; height: 64px; margin-bottom: 8px }
.end { margin-top: auto; padding-top: 24px; display: grid; gap: 8px }
.button { font: inherit; font-weight: 700; min-height: 52px; padding: 10px 16px; display: grid; place-items: center; text-align: center; border: 1.5px solid var(--edge); border-radius: 4px; background: none; color: var(--cream); text-decoration: none; cursor: pointer }
.button.main { background: var(--lamp); border-color: var(--lamp); color: #1c0f02 }
.leave { min-height: 48px; display: grid; place-items: center; color: var(--soft); text-decoration: none }
:focus-visible { outline: 3px solid var(--lamp); outline-offset: 3px }
.slip :focus-visible { outline-color: var(--mark) }
@media (prefers-reduced-motion: no-preference) {
    .slip { animation: print .5s cubic-bezier(.2, .7, .3, 1) }
    @keyframes print { from { clip-path: inset(0 0 100% 0); transform: translateY(-12px) } to { clip-path: inset(0); transform: none } }
}
</style>
</head>
<body>
<main>
<div class="row">
<div class="shop">
@if ($logo !== '')
<img src="{{ $logo }}" alt="" width="44" height="44">
@endif
<div><h1>{{ $shop }}</h1><p class="small soft">پرداخت کارت به کارت</p></div>
</div>
<div id="time" role="timer"><span class="big digits" id="clock"></span> <span class="small soft">مانده</span></div>
</div>
<div class="track" id="track" aria-hidden="true"><i></i></div>

<div class="slot"></div>
<div class="slip" id="paying">
<p>دقیقاً این مبلغ را کارت به کارت کنید</p>
<div class="row">
<div><span class="big digits amount" style="--length: {{ strlen($amount) }}">{{ $persian($same) }}<span class="mark">{{ $persian(substr($amount, strlen($same))) }}</span></span><span class="unit">ریال</span></div>
<button type="button" class="copy" data-copy="{{ $rials }}" aria-label="کپی مبلغ">{!! $copy !!}</button>
</div>
<p class="small soft">برابر با <span class="digits">{{ $persian(number_format(intdiv($rials, 10))) }}</span> تومان</p>
<p class="keep">رقم‌های آخر را گرد نکنید؛ پرداخت شما را نشان می‌دهند.</p>
<hr>
@if (count($cards) > 1)
<p><b>به یکی از این کارت‌ها</b></p>
@endif
@foreach ($cards as $card)
<div class="row to">
<div><p class="small soft">{{ count($cards) > 1 ? '' : 'به کارت ' }}{{ $card->holder }}@if ($card->bank !== '')، {{ $card->bank }}@endif</p>
<span class="digits card">{{ $persian($card->grouped()) }}</span></div>
<button type="button" class="copy" data-copy="{{ $card->number }}" aria-label="کپی شماره کارت{{ count($cards) > 1 ? ' '.$card->bank : '' }}">{!! $copy !!}</button>
</div>
@endforeach
</div>
<div class="slip done" id="paid" hidden>
<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>
<p><b>پرداخت شما رسید</b></p>
<p class="soft">در حال بازگشت به فروشگاه…</p>
</div>

<div class="after" id="message" role="status"><b></b><span class="soft"></span></div>
<p id="copied" role="status" class="small soft after" hidden>کپی شد.</p>

<div class="end">
<button type="button" class="button" id="claim">واریز کردم، ولی تأیید نشد</button>
<a class="button main" id="done" href="{{ $back }}" hidden>بازگشت به فروشگاه</a>
<a class="leave" id="leave" href="{{ $back }}">انصراف و بازگشت به فروشگاه</a>
</div>
</main>

<script>
(() => {
    const $ = id => document.getElementById(id);
    const urls = @json(['status' => $statusUrl, 'claim' => $claimUrl]);
    let state = @json($state), ends = 0, over = false;
    const total = @json($total);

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
</script>
</body>
</html>
