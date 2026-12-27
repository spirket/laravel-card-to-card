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
{!! file_get_contents(\Negahi\CardToCard\Settings::RESOURCES.'/phones.css') !!}
/* To change the colours, publish this view and add them here. */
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
const page = {!! Illuminate\Support\Js::from(['base' => route('card-to-card.phones.index'), 'token' => csrf_token()]) !!};
{!! file_get_contents(\Negahi\CardToCard\Settings::RESOURCES.'/phones.js') !!}
</script>
</body>
</html>
