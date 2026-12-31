@php
    $hari = $o->trial_days;
    $cuba = $hari ? trans_choice('Try free for :n day|Try free for :n days', $hari, ['n' => $hari]) : __('Register your shop');
    $ada = [['order', 'a', __('Orders from everywhere'), __('Shopee, TikTok Shop, Lazada, Shopify, WhatsApp and your own shop in one list.')], ['lori', 'b', __('Couriers'), __('Compare prices, book and print labels for many orders at once.')], ['imbas', 'c', __('Pick and pack'), __('Scan every parcel so the right items go out.')], ['stok', 'a', __('Stock'), __('One count for every channel, across several warehouses.')],
        ['kaunter', 'b', __('Counter'), __('Sell in person with receipts and a till for each shift.')], ['beg', 'c', __('Online shop'), __('One link where buyers order and pay by themselves.')], ['invois', 'a', __('e-Invoice'), __('Sent to LHDN MyInvois every month, or when a buyer asks.')], ['laporan', 'b', __('Reports'), __('Sales, profit, COD money and commission.')]];
    $soal = array_filter([
        [__('Is my card charged every month?'), __('No. You get a reminder before the plan ends and pay when you are ready.')],
        [__('What if I get more orders than the plan covers?'), __('Orders keep coming in. You move to a bigger plan the next time you pay.')],
        [__('What happens to my data if I stop paying?'), __('It stays. You can still open and download everything, but new orders stop until you pay again.')],
        [__('Can I change plan halfway?'), __('Yes. A bigger plan starts at once, and what is left of the old plan becomes extra days.')],
    ]);
@endphp
<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head><x-head :title="__('Plans and prices')" /><meta name="description" content="{{ __('All your orders, stock and parcels in one place.') }}"></head>
<body class="hz">
<header class="hz-a"><a href="{{ route('pricing') }}"><img src="{{ asset('img/logo.svg') }}" alt="{{ config('app.name') }}" height="34"></a><x-lang /><a class="bt" href="{{ route('login') }}"><x-ico n="keluar" />{{ auth()->check() ? __('Open Orderia') : __('Log in') }}</a></header>
<main>
<section class="hz-m"><div><h1>{{ __('All your orders, stock and parcels in one place.') }}</h1><p>{{ __('For shops that sell on marketplaces, WhatsApp and their own page, from a few orders to thousands a day.') }}</p><div class="hz-b"><a class="bt h besar" href="{{ route('register') }}"><x-ico n="main" />{{ $cuba }}</a>@if ($o->phone)<a class="bt besar" href="https://wa.me/{{ $o->phone }}" target="_blank" rel="noopener"><x-ico n="wa" />{{ __('Ask us') }}</a>@endif</div>@if ($hari)<small>{{ __('No card needed.') }}</small>@endif</div>
    <figure><img src="{{ asset('img/masuk.webp') }}" alt="" width="900" height="900"></figure></section>
<form class="hz-p" action="{{ route('register') }}" id="plans">
    <div class="la-k"><div><h2>{{ __('Choose a plan') }}</h2><p class="kelabu">{{ __('Every plan has every feature. Only the limits differ.') }}</p></div><x-pelan-tempoh :plans="$plans" /></div>
    <div class="pl-g">@foreach ($plans as $i => $x)<x-pelan-kad :p="$x" :i="$i"><button @class(['bt', 'h' => $i === 1 || $plans->count() === 1, 'l' => $i !== 1 && $plans->count() > 1]) name="plan" value="{{ $x->id }}"><x-ico n="ok" />{{ $hari ? __('Start with :p', ['p' => $x->name]) : __('Choose :p', ['p' => $x->name]) }}</button></x-pelan-kad>@endforeach</div>
</form>
<section class="hz-f"><h2>{{ __('In every plan') }}</h2><ul>@foreach ($ada as [$i, $w, $h, $d])<li><i class="k{{ $w }}"><x-ico :n="$i" s="21" /></i><div><strong>{{ $h }}</strong><span>{{ $d }}</span></div></li>@endforeach</ul></section>
<section class="hz-s"><h2>{{ __('Questions people ask') }}</h2>@foreach ($soal as [$a, $b])<details @if ($loop->first) open @endif><summary>{{ $a }}<x-ico n="bawah" s="18" /></summary><p>{{ $b }}</p></details>@endforeach</section>
</main>
<footer class="hz-k"><img src="{{ asset('img/logo.svg') }}" alt="{{ config('app.name') }}" height="24"><p>{{ implode(', ', array_filter([$o->name, $o->reg_no, $o->email])) }}</p></footer>
</body>
</html>
