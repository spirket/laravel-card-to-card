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
{!! file_get_contents(\Negahi\CardToCard\Settings::RESOURCES.'/pay.css') !!}
/* To change the colours, publish this view and add them here. */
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
<span class="digits card">{{ $persian(\Negahi\CardToCard\Card::grouped($card->number)) }}</span></div>
<button type="button" class="copy" data-copy="{{ $card->number }}" aria-label="کپی شماره کارت{{ count($cards) > 1 ? ' '.$card->bank : '' }}">{!! $copy !!}</button>
</div>
@if ($card->account.$card->sheba !== '')
<details>
<summary class="small">{{ $card->account !== '' ? 'شماره حساب' : '' }}{{ $card->account !== '' && $card->sheba !== '' ? ' و ' : '' }}{{ $card->sheba !== '' ? 'شبا' : '' }}</summary>
@if ($card->account !== '')
<div class="row way">
<div><p class="small soft">شماره حساب</p>
<span class="digits number">{{ $persian($card->account) }}</span></div>
<button type="button" class="copy" data-copy="{{ $card->account }}" aria-label="کپی شماره حساب">{!! $copy !!}</button>
</div>
@endif
@if ($card->sheba !== '')
<div class="row way">
<div><p class="small soft">شبا</p>
<span class="digits number">{{ $persian(\Negahi\CardToCard\Card::grouped($card->sheba)) }}</span></div>
<button type="button" class="copy" data-copy="{{ $card->sheba }}" aria-label="کپی شبا">{!! $copy !!}</button>
</div>
<p class="small soft">انتقال با شبا گاهی چند ساعت طول می‌کشد. بعد از آن، دکمه «واریز کردم، ولی تأیید نشد» را بزنید تا فروشنده بررسی کند.</p>
@endif
</details>
@endif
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
const page = {!! Illuminate\Support\Js::from(['urls' => ['status' => $statusUrl, 'claim' => $claimUrl], 'state' => $state, 'total' => $total]) !!};
{!! file_get_contents(\Negahi\CardToCard\Settings::RESOURCES.'/pay.js') !!}
</script>
</body>
</html>
