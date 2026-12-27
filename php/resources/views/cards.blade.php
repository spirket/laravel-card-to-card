@php
    $persian = static fn (string $text): string => strtr($text, array_combine(range('0', '9'), ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹']));
@endphp
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#0a0b0d">
<meta name="robots" content="noindex">
<title>کارت‌های فروشگاه، {{ $shop }}</title>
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
<h2>کارت‌هایی که مشتری‌ها به آن‌ها واریز می‌کنند</h2>
@if ($cards === [])
<p class="soft" style="margin: 8px 0 28px">هنوز کارتی نیست، پس مشتری‌ها کارت به کارت را نمی‌بینند.</p>
@else
<ul>
@foreach ($cards as $card)
<li class="card" data-card="{{ $card['id'] }}">
<span class="dot{{ $card['phone'] === 'online' ? ' on' : '' }}"></span>
<div><b class="digits">{{ $persian(\Negahi\CardToCard\Card::grouped($card['number'])) }}</b>
<p class="small">{{ $card['holder'] }}@if ($card['bank'] !== '')، {{ $card['bank'] }}@endif</p>
@if ($card['phone'] === 'online')
<p class="small soft">مشتری‌ها آن را می‌بینند</p>
@elseif ($card['phone'] === 'away')
<p class="small off">گوشی‌اش در دسترس نیست، پس مشتری‌ها آن را نمی‌بینند</p>
@else
<p class="small off">پیامک بانکش را در برنامه انتخاب کنید تا مشتری‌ها آن را ببینند</p>
@endif
</div>
@if ($card['changeable'])
<div class="buttons"><button type="button" class="button plain" data-change>ویرایش</button><button type="button" class="button cut" data-remove>بردار</button></div>
@else
<p class="small soft">از تنظیمات سایت</p>
@endif
</li>
@endforeach
</ul>
@endif
<form id="card" novalidate>
<h2 id="title">کارت تازه</h2>
<label for="number">شماره کارت</label>
<input id="number" class="latin" inputmode="numeric" maxlength="30" autocomplete="off" aria-describedby="fixed number-wrong">
<p id="fixed" class="small soft" hidden>شماره عوض نمی‌شود. برای شماره دیگر، کارت تازه اضافه کنید.</p>
<p id="number-wrong" class="small off" role="alert"></p>
<label for="holder">نام صاحب کارت</label>
<input id="holder" maxlength="100" autocomplete="off" aria-describedby="holder-wrong">
<p id="holder-wrong" class="small off" role="alert"></p>
<label for="bank">بانک</label>
<input id="bank" maxlength="50" autocomplete="off" aria-describedby="bank-wrong">
<p id="bank-wrong" class="small off" role="alert"></p>
<details id="more">
<summary>شماره حساب و شبا، اگر بخواهید</summary>
<div>
<label for="account">شماره حساب</label>
<input id="account" class="latin" maxlength="40" autocomplete="off" aria-describedby="account-wrong">
<p id="account-wrong" class="small off" role="alert"></p>
<label for="sheba">شبا</label>
<input id="sheba" class="latin" maxlength="40" autocomplete="off" aria-describedby="sheba-wrong">
<p id="sheba-wrong" class="small off" role="alert"></p>
</div>
</details>
<button class="button main" id="save">افزودن کارت</button>
<button type="button" class="button" id="cancel" hidden>انصراف</button>
</form>
</section>

<section id="added" hidden>
<h2>کارت اضافه شد</h2>
<p class="soft" id="added-text" style="margin-top: 8px"></p>
<div class="buttons"><button type="button" class="button main" id="again">دیدن کارت‌ها</button></div>
</section>
<p id="error" class="off" role="alert" style="margin-top: 16px"></p>
</main>

<script>
const page = {!! Illuminate\Support\Js::from(['base' => route('card-to-card.cards.index'), 'token' => csrf_token(), 'cards' => $cards]) !!};
{!! file_get_contents(\Negahi\CardToCard\Settings::RESOURCES.'/cards.js') !!}
</script>
</body>
</html>
