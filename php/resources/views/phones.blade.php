@php
    $persian = static fn (string $text): string => strtr($text, array_combine(range('0', '9'), ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹']));
    $ago = static function (int $time) use ($persian): string {
        $minutes = intdiv(max(0, now()->getTimestamp() - $time), 60);

        return match (true) {
            $minutes < 1 => 'همین حالا',
            $minutes < 60 => $persian("$minutes دقیقه پیش"),
            $minutes < 1440 => $persian(intdiv($minutes, 60).' ساعت پیش'),
            default => $persian(intdiv($minutes, 1440).' روز پیش'),
        };
    };
@endphp
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#0a0b0d">
<meta name="robots" content="noindex">
<title>گوشی‌های فروشگاه، {{ $shop }}</title>
<style>
@font-face { font-family: Vazirmatn; src: url("{{ route('card-to-card.font', 'vazirmatn') }}"); font-weight: 100 900; font-display: swap }
/* To change the colours, publish this view. */
:root { color-scheme: dark; --night: #0a0b0d; --deep: #15171b; --line: #2c3037; --edge: #666d79; --soft: #a4a9b2; --cream: #f6e3c5; --lamp: #ff9d45; --red: #ff8a75 }
* { box-sizing: border-box }
[hidden] { display: none !important }
body { margin: 0; background: var(--night); color: var(--cream); font: 16px/1.7 Vazirmatn, "Segoe UI", Tahoma, sans-serif }
main { max-width: 860px; margin: 0 auto; padding: 24px 20px 48px }
p, h1, h2, ul, ol { margin: 0 }
h1 { font-size: 18px; line-height: 1.5; overflow-wrap: anywhere }
h2 { font-size: 22px; line-height: 1.5; text-wrap: balance }
.shop { display: flex; align-items: center; gap: 12px; margin-bottom: 36px }
.shop img { flex: none; border-radius: 4px; object-fit: cover; background: var(--cream) }
.soft { color: var(--soft) }
.small { font-size: 14px }
.digits { direction: ltr; unicode-bidi: isolate; white-space: nowrap }
.button { font: inherit; font-weight: 700; min-height: 52px; padding: 10px 20px; display: inline-grid; place-items: center; text-align: center; border: 1.5px solid var(--edge); border-radius: 4px; background: none; color: var(--cream); text-decoration: none; cursor: pointer }
.button.main { background: var(--lamp); border-color: var(--lamp); color: #1c0f02 }
.button.cut { border-color: transparent; color: var(--red); min-height: 48px; padding-inline: 8px }
.button:disabled { opacity: .6; cursor: default }
a { color: var(--cream) }
:focus-visible { outline: 3px solid var(--lamp); outline-offset: 3px }

ul { list-style: none; padding: 0; margin: 12px 0 28px }
li.phone { display: flex; align-items: center; gap: 14px; padding: 14px 0; border-bottom: 1px solid var(--line) }
li.phone > div { flex: 1; min-width: 0; overflow-wrap: anywhere }
.dot { flex: none; width: 12px; height: 12px; border-radius: 50%; border: 2px solid var(--lamp) }
.dot.on { background: var(--cream); border-color: var(--cream) }
.off { color: var(--lamp) }

form { display: grid; gap: 8px; max-width: 420px }
input { font: inherit; min-height: 52px; padding: 10px 14px; border: 1.5px solid var(--edge); border-radius: 4px; background: var(--deep); color: var(--cream) }

.link { display: grid; gap: 28px; grid-template-columns: minmax(0, 300px) minmax(0, 1fr); align-items: start }
.qr { background: #fff; border-radius: 4px }
.qr img { display: block; width: 100%; aspect-ratio: 1 }
.track { height: 4px; margin-top: 12px; border-radius: 2px; background: var(--line); overflow: hidden }
.track i { display: block; height: 100%; border-radius: 2px; background: var(--cream) }
.last { color: var(--lamp) }
.track.last i { background: var(--lamp) }
.code { display: block; width: fit-content; font-size: 32px; font-weight: 700; line-height: 1.4; letter-spacing: 2px; color: var(--lamp) }
.address { overflow-wrap: anywhere; direction: ltr; text-align: right }
.steps { display: grid; gap: 22px }
.buttons { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 28px }
/* The link opens the app, so it is only for a page that is open on the phone itself. */
@media (hover: hover) and (pointer: fine) { #open { display: none } }
@media (pointer: coarse) and (max-width: 640px) { .steps { order: -1 } }
@media (max-width: 640px) { .link { grid-template-columns: 1fr } .qr { max-width: 300px } }
</style>
</head>
<body>
<main>
<div class="shop">
@if ($logo !== '')
<img src="{{ $logo }}" alt="" width="44" height="44">
@endif
<div><h1>{{ $shop }}</h1><p class="small soft">کارت به کارت</p></div>
</div>

<section id="list">
<h2>گوشی‌هایی که پرداخت‌ها را تأیید می‌کنند</h2>
@if ($phones === [])
<p class="soft" style="margin: 8px 0 28px">هنوز گوشی‌ای وصل نیست، پس مشتری‌ها کارت به کارت را نمی‌بینند.</p>
@else
<ul>
@foreach ($phones as $phone)
<li class="phone">
<span class="dot{{ $phone['online'] ? ' on' : '' }}"></span>
<div><b>{{ $phone['name'] }}</b><p class="small {{ $phone['online'] ? 'soft' : 'off' }}">{{ $phone['online'] ? '' : 'در دسترس نیست، ' }}آخرین تماس {{ $ago($phone['last_seen_at']) }}</p></div>
<button type="button" class="button cut" data-cut="{{ $phone['id'] }}" data-name="{{ $phone['name'] }}">قطع کن</button>
</li>
@endforeach
</ul>
@endif
<form id="add">
<label for="name">نام گوشی تازه</label>
<input id="name" name="name" maxlength="50" placeholder="مثلاً گوشی فروشگاه" autocomplete="off">
<button class="button main">اتصال گوشی</button>
</form>
</section>

<section id="link" hidden>
<div class="link">
<div>
<div class="qr"><img id="qr" alt="کد QR اتصال"></div>
<div class="track" id="track" aria-hidden="true"><i></i></div>
<p class="small soft" style="margin-top: 6px"><span class="digits" id="clock"></span> مانده</p>
</div>
<div class="steps">
<h2>این کد را با برنامه اسکن کنید</h2>
@if ($appUrl !== '')
<p>برنامه را روی گوشی‌ای نصب کنید که پیامک بانک به آن می‌آید. <a href="{{ $appUrl }}">دریافت برنامه</a></p>
@else
<p>برنامه را روی گوشی‌ای باز کنید که پیامک بانک به آن می‌آید.</p>
@endif
<a class="button main" id="open">باز کردن برنامه در همین گوشی</a>
<div><p class="soft">دوربین ندارید؟ این دو را در برنامه بنویسید.</p>
<p class="address" id="address"></p>
<p class="code digits" id="code"></p></div>
<p class="small soft">هر کس این کد را داشته باشد می‌تواند پرداخت‌ها را تأیید کند. آن را برای کسی نفرستید. کد فقط یک بار کار می‌کند.</p>
</div>
</div>
<div class="buttons"><button type="button" class="button" id="back">بازگشت</button></div>
</section>

<section id="over" hidden>
<h2 id="over-title"></h2>
<p class="soft" id="over-text" style="margin-top: 8px"></p>
<div class="buttons"><button type="button" class="button main" id="again"></button></div>
</section>
<p id="error" class="off" role="alert" style="margin-top: 16px"></p>
</main>

<script>
(() => {
    const $ = id => document.getElementById(id), base = @json(route('card-to-card.phones.index')), token = @json(csrf_token());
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
</script>
</body>
</html>
