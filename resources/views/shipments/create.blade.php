@php
    $all = config('orderia.couriers');
    $rows = $orders->map(function ($o) use ($quotes, $pickup) {
        $q = $quotes[$o->id] ?? [];
        $own = collect($q)->firstWhere('courier', $o->courier);

        return (object) ['o' => $o, 'q' => $q, 'pick' => old("service.$o->id", ($own ?? $q[0] ?? ['id' => ''])['id']), 'grams' => $pickup ? \App\Support\ShipDesk::grams($o, $pickup) : 0];
    });
    $can = $rows->filter(fn ($r) => $r->q);
    $sum = $can->sum(fn ($r) => ($s = collect($r->q)->firstWhere('id', $r->pick)) ? $s['price'] + $s['fee'] : 0);
    $offer = $can->flatMap(fn ($r) => array_column($r->q, 'courier'))->unique()->values();
@endphp
<x-layout :title="__('Book courier')" at="orders" tab="processing" :back="route('orders', ['tab' => 'processing'])">
@if ($why)
<section class="kd"><div class="kosong besar"><x-ico n="amaran" s="40" /><strong>{{ __('Prices are not available') }}</strong><p>{{ $why }}</p>
    <div class="tindak tengah"><a class="bt h" href="{{ route('shipments.create') }}"><x-ico n="semula" />{{ __('Try again') }}</a>@can('admin')<a class="bt" href="{{ route('courier') }}"><x-ico n="tetapan" />{{ __('Courier settings') }}</a>@endcan</div></div></section>
@else
<form method="post" action="{{ route('shipments.store') }}" class="gm" data-kurier>@csrf
<input type="hidden" name="token" value="{{ $p['token'] }}"><input type="hidden" name="seen" value="{{ $sum }}">
<section class="kd jadual-kd">
    <div class="kh"><div><h2>{{ trans_choice(':n order|:n orders', $orders->count(), ['n' => $orders->count()]) }}</h2>
        @if ($p['left'] || $p['skip'])<p class="kelabu">{{ $p['left'] ? __('Book these first. :n more are waiting.', ['n' => number_format($p['left'])]) : trans_choice(':n order left out: already booked, on hold or self pickup.|:n orders left out: already booked, on hold or self pickup.', $p['skip'], ['n' => number_format($p['skip'])]) }}</p>@endif</div>
        @if ($offer->isNotEmpty())<label class="semua-k"><span>{{ __('For all orders') }}</span><select data-semua-k><option value="">{{ __('My choices') }}</option><option value="own">{{ __('Courier on the order') }}</option><option value="low">{{ __('Cheapest') }}</option>@foreach ($offer as $k)<option value="{{ $k }}">{{ __($all[$k]['name']) }}</option>@endforeach</select></label>@endif</div>
    @foreach ($rows as $r)
    <div class="tb tb-k" data-baris data-asal="{{ $r->o->courier }}">
        <div class="kt"><x-tanda :c="$r->o->courierInfo()" s="38" data-tanda /><div><strong>{{ $r->o->name }}</strong><span class="kelabu">{{ $r->o->place() }}</span></div></div>
        <div class="kn"><a class="ln" href="{{ route('orders.show', $r->o) }}">#{{ $r->o->number }}</a><span class="kelabu">{{ number_format($r->grams / 1000, 2) }} kg</span>@if ($c = \App\Support\ShipDesk::cod($r->o))<span class="st b-cod">COD {{ rm($c) }}</span>@endif</div>
        @if ($r->q)
        <select name="service[{{ $r->o->id }}]" aria-label="{{ __('Courier for order #:n', ['n' => $r->o->number]) }}">
            @foreach ($r->q as $s)<option value="{{ $s['id'] }}" data-rm="{{ $s['price'] + $s['fee'] }}" data-k="{{ $s['courier'] }}" @selected($r->pick === $s['id'])>{{ rm($s['price'] + $s['fee']) }}, {{ $s['name'] }}</option>@endforeach
            <option value="" @selected(! $r->pick)>{{ __('Do not book') }}</option></select>
        @else<span class="tiada-k"><x-ico n="amaran" s="18" />{{ __('No courier can take this order. Check the address, phone and COD amount.') }}</span>@endif
    </div>
    @endforeach
</section>
<aside class="kd ringkas"><h2>{{ __('Booking') }}</h2>
    <label class="md">{{ __('Pickup date') }}<input type="date" name="pickup_on" required min="{{ today()->toDateString() }}" max="{{ today()->addDays(13)->toDateString() }}" value="{{ old('pickup_on', $day->toDateString()) }}"></label>
    <div class="pecah" data-pecah>@foreach ($offer as $k)<div class="du" data-kira="{{ $k }}" hidden><span class="nk"><x-tanda :c="$all[$k]" s="26" />{{ __($all[$k]['name']) }}</span><strong></strong></div>@endforeach</div>
    <div class="du besar"><strong>{{ __('Total') }}</strong><strong data-jumlah-k>{{ rm($sum) }}</strong></div>
    @if ($balance !== null)<div class="du baki" data-baki="{{ $balance }}"><span>{{ __('EasyParcel wallet') }}</span><strong>{{ rm($balance) }}</strong></div>
    <p class="nota-kos" data-kurang-baki hidden><x-ico n="amaran" s="18" /><span>{{ __('The wallet does not have enough money. Top it up at EasyParcel first.') }}</span></p>@endif
    <button class="bt h besar" data-tempah @disabled($can->isEmpty())><x-ico n="lori" /><span data-kata="{{ __('Book :n parcels') }}">{{ __('Book couriers') }}</span></button>
    <p class="kelabu">{{ __('The money is taken from your EasyParcel wallet. COD prices include the COD fee.') }}</p>
</aside>
</form>
@endif
</x-layout>
