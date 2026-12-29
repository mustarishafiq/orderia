@php
    use App\Support\ShipDesk;
    $all = config('orderia.couriers');
    $cost = fn ($s) => $s['price'] + $s['fee'];
    $rows = $orders->map(function ($o) use ($quotes, $places, $cost) {
        // Satu harga bagi setiap courier, servisnya yang paling murah, disusun dari harga terendah.
        $q = collect($quotes[$o->id] ?? [])->sortBy($cost)->unique('courier')->keyBy('courier');
        $pick = old("service.$o->id");
        $now = $q->firstWhere('id', $pick) ?? $q[$o->courier] ?? $q->first();

        return (object) ['o' => $o, 'q' => $q, 'now' => $now, 'on' => $q->isNotEmpty() && (! old('service') || $pick), 'grams' => $places ? ShipDesk::grams($o, $places[$o->warehouse_id]) : 0];
    });
    $can = $rows->filter(fn ($r) => $r->q->isNotEmpty());
    $offer = collect(array_keys($all))->filter(fn ($k) => $can->contains(fn ($r) => isset($r->q[$k])))->values();
    $low = $can->sum(fn ($r) => $cost($r->q->first()));
    $own = $can->sum(fn ($r) => $cost($r->q[$r->o->courier] ?? $r->q->first()));
    $sum = $can->where('on', true)->sum(fn ($r) => $cost($r->now));
@endphp
<x-layout :title="__('Book courier')" at="orders" tab="processing" :back="route('orders', ['tab' => 'processing'])">
@if ($why)
<section class="kd"><div class="kosong besar"><x-ico n="amaran" s="40" /><strong>{{ __('Prices are not available') }}</strong><p>{{ $why }}</p>
    <div class="tindak tengah"><a class="bt h" href="{{ route('shipments.create') }}"><x-ico n="semula" />{{ __('Try again') }}</a>@can('admin')<a class="bt" href="{{ route('courier') }}"><x-ico n="tetapan" />{{ __('Courier settings') }}</a>@endcan</div></div></section>
@else
<form method="post" action="{{ route('shipments.store') }}" class="gl" data-kurier>@csrf
<input type="hidden" name="token" value="{{ $p['token'] }}"><input type="hidden" name="seen" value="{{ $sum }}">
<section class="kd hala">
    <div class="hala-t"><h2>{{ trans_choice(':n order to send|:n orders to send', $orders->count(), ['n' => $orders->count()]) }}</h2>
        <p class="kelabu">{{ $p['left'] ? __('Book these first. :n more are waiting.', ['n' => number_format($p['left'])]) : ($p['skip'] ? trans_choice(':n order left out: already booked, on hold or self pickup.|:n orders left out: already booked, on hold or self pickup.', $p['skip'], ['n' => number_format($p['skip'])]) : __('Tap a courier to change it, or choose one for every order.')) }}</p></div>
    @if ($can->isNotEmpty())
    <div class="cepat"><button type="button" data-semua-k="low" aria-pressed="false"><x-ico n="duit" /><span>{{ __('Cheapest') }}<strong>{{ rm($low) }}</strong></span></button><button type="button" data-semua-k="own" aria-pressed="true"><x-ico n="order" /><span>{{ __('Courier on the order') }}<strong>{{ rm($own) }}</strong></span></button><button type="button" data-satu data-kata="{{ __('Orders this courier cannot take keep their own courier.') }}" aria-pressed="false" aria-haspopup="dialog"><x-ico n="lori" /><span><em data-satu-n data-asal-n="{{ __('One courier for all') }}">{{ __('One courier for all') }}</em><strong data-satu-rm data-asal-rm="{{ __('Choose') }}">{{ __('Choose') }}</strong></span><x-ico n="bawah" s="18" /></button></div>
    @endif
    <label class="md">{{ __('Pickup date') }}<input type="date" name="pickup_on" required min="{{ today()->toDateString() }}" max="{{ today()->addDays(13)->toDateString() }}" value="{{ old('pickup_on', $day->toDateString()) }}"></label>
</section>
<section class="kd jadual-kd" data-perkataan="{{ json_encode(['low' => __('Lowest price'), 'save' => __('Save :rm'), 'more' => __(':n more'), 'some' => __(':n of :all orders'), 'all' => __('All orders'), 'one' => __('Courier for order #:n')]) }}">
    <div class="tb tb-k th" aria-hidden="true"><span></span><span>{{ __('Order') }}</span><span>{{ __('Going to') }}</span><span>{{ __('Courier and price') }}</span><span></span></div>
    @foreach ($rows as $r)
    <div @class(['tb tb-k', 'tak' => ! $r->on]) data-baris="{{ $r->o->number }}" data-asal="{{ $r->o->courier }}" data-nama="{{ $r->o->name }}, {{ $r->o->place() }}" data-harga="{{ $r->q->map(fn ($s, $k) => [$s['id'], $k, $cost($s), $s['name']])->values()->toJson() }}">
        <input type="checkbox" data-hantar-ni aria-label="{{ __('Book order #:n', ['n' => $r->o->number]) }}" @checked($r->on) @disabled($r->q->isEmpty())>
        <div class="hi"><x-pic :p="$r->o->items[0]?->product" :name="$r->o->items[0]?->name" s="46" /><div><strong>{{ $r->o->name }}</strong><span class="kelabu"><a class="ln" href="{{ route('orders.show', $r->o) }}">#{{ $r->o->number }}</a>@if ($c = ShipDesk::cod($r->o)) <span class="st b-cod">COD {{ rm($c) }}</span>@endif</span></div></div>
        <div class="ke"><strong>{{ $r->o->place() }}</strong><span class="kelabu">{{ number_format($r->grams / 1000, 2) }} kg{{ $gudang && $r->o->warehouse ? ', '.__('from :w', ['w' => $r->o->warehouse->name]) : '' }}</span></div>
        @if ($r->q->isNotEmpty())
        <input type="hidden" name="service[{{ $r->o->id }}]" value="{{ $r->now['id'] }}" @disabled(! $r->on)>
        <button type="button" class="pk" data-tukar aria-haspopup="dialog"><x-tanda :c="$all[$r->now['courier']]" s="32" /><span><strong data-pk-n>{{ __($all[$r->now['courier']]['name']) }}</strong></span><b data-pk-rm>{{ rm($cost($r->now)) }}</b><x-ico n="bawah" s="18" /></button>
        <div class="jm"><span class="mu"><x-ico n="ok" s="17" />{{ __('Lowest price') }}</span><button type="button" class="ji" data-murah hidden><x-ico n="duit" s="19" /><span></span></button></div>
        @else<p class="tiada-k"><x-ico n="amaran" s="18" />{{ __('No courier can take this order. Check the address, phone and COD amount.') }}</p>@endif
    </div>
    @endforeach
</section>
@foreach ($offer as $k)<template data-c="{{ $k }}" data-n="{{ __($all[$k]['name']) }}"><x-tanda :c="$all[$k]" s="36" /></template>@endforeach
<div class="palang">
    <div class="kiraan" data-kiraan></div>
    @if ($balance !== null)<div class="dompet" data-baki="{{ $balance }}"><small>{{ __('EasyParcel wallet') }}</small><strong>{{ rm($balance) }}</strong></div>@endif
    <div class="jum-b"><small data-bil-k="{{ __(':n parcels') }}">{{ __('Total') }}</small><strong data-jumlah-k>{{ rm($sum) }}</strong></div>
    <button class="bt h" data-tempah @disabled($can->isEmpty())><x-ico n="lori" /><span>{{ __('Book couriers') }}</span></button>
    @if ($balance !== null)<p class="nota-kos" data-kurang-baki hidden><x-ico n="amaran" s="18" /><span>{{ __('The wallet does not have enough money. Top it up at EasyParcel first.') }}</span></p>@endif
</div>
<p class="kelabu kaki">{{ __('Money is taken from your EasyParcel wallet, and COD prices include the COD fee.') }}</p>
</form>
<x-panel id="p-courier" :title="__('Choose a courier')">
    <p class="kelabu" data-untuk></p>
    @if ($offer->count() > 7)<label class="cari"><x-ico n="cari" /><span class="sr">{{ __('Search couriers') }}</span><input type="search" data-cari-k placeholder="{{ __('Courier name') }}"></label>@endif
    <div class="pkl" data-senarai-k></div>
</x-panel>
@endif
</x-layout>
