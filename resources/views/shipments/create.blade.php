@php
    use App\Support\ShipDesk;
    $all = config('orderia.couriers');
    $rows = $orders->map(function ($o) use ($quotes, $pickup) {
        // Satu harga bagi setiap courier: servisnya yang paling murah.
        $q = collect($quotes[$o->id] ?? [])->unique('courier')->keyBy('courier');
        $pick = old("service.$o->id");

        return (object) ['o' => $o, 'q' => $q, 'pick' => $pick ?? ($q[$o->courier] ?? $q->first())['id'] ?? '', 'on' => $q->isNotEmpty() && (! old('service') || $pick), 'grams' => $pickup ? ShipDesk::grams($o, $pickup) : 0];
    });
    $can = $rows->filter(fn ($r) => $r->q->isNotEmpty());
    $offer = collect(array_keys($all))->filter(fn ($k) => $can->contains(fn ($r) => isset($r->q[$k])))->values();
    $cost = fn ($s) => $s['price'] + $s['fee'];
    $low = $can->sum(fn ($r) => $cost($r->q->first()));
    $own = $can->sum(fn ($r) => $cost($r->q[$r->o->courier] ?? $r->q->first()));
    $sum = $can->where('on', true)->sum(fn ($r) => ($s = $r->q->firstWhere('id', $r->pick)) ? $cost($s) : 0);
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
        <p class="kelabu">{{ $p['left'] ? __('Book these first. :n more are waiting.', ['n' => number_format($p['left'])]) : ($p['skip'] ? trans_choice(':n order left out: already booked, on hold or self pickup.|:n orders left out: already booked, on hold or self pickup.', $p['skip'], ['n' => number_format($p['skip'])]) : __('Pick a price for each order, or one choice for all.')) }}</p></div>
    @if ($can->isNotEmpty())
    <div class="cepat"><button type="button" data-semua-k="low" aria-pressed="false"><x-ico n="duit" /><span>{{ __('Cheapest') }}<strong>{{ rm($low) }}</strong></span></button><button type="button" data-semua-k="own" aria-pressed="true"><x-ico n="order" /><span>{{ __('Courier on the order') }}<strong>{{ rm($own) }}</strong></span></button></div>
    @endif
    <label class="md">{{ __('Pickup date') }}<input type="date" name="pickup_on" required min="{{ today()->toDateString() }}" max="{{ today()->addDays(13)->toDateString() }}" value="{{ old('pickup_on', $day->toDateString()) }}"></label>
</section>
<section class="kd jadual-kd harga" style="--n: {{ max(1, $offer->count()) }}">
    @if ($offer->isNotEmpty())
    <div class="hb hb-t"><span class="kelabu">{{ __('Choose one courier for all') }}</span><div class="pilihan">@foreach ($offer as $k)<button type="button" data-semua-k="{{ $k }}" aria-pressed="false"><x-tanda :c="$all[$k]" s="28" /><span>{{ __($all[$k]['name']) }}</span></button>@endforeach</div></div>
    @endif
    @foreach ($rows as $r)
    <div @class(['hb', 'tak' => ! $r->on]) data-baris data-asal="{{ $r->o->courier }}">
        <div class="hi"><input type="checkbox" data-hantar-ni aria-label="{{ __('Book order #:n', ['n' => $r->o->number]) }}" @checked($r->on) @disabled($r->q->isEmpty())><x-pic :p="$r->o->items[0]?->product" :name="$r->o->items[0]?->name" s="46" />
            <div><strong>{{ $r->o->name }}</strong><span class="kelabu"><a class="ln" href="{{ route('orders.show', $r->o) }}">#{{ $r->o->number }}</a> {{ $r->o->place() }}, {{ number_format($r->grams / 1000, 2) }} kg</span>@if ($c = ShipDesk::cod($r->o))<span class="st b-cod">COD {{ rm($c) }}</span>@endif</div></div>
        @if ($r->q->isNotEmpty())
        <div class="pilihan" role="radiogroup" aria-label="{{ __('Courier for order #:n', ['n' => $r->o->number]) }}">@foreach ($offer as $k)@if ($s = $r->q[$k] ?? null)<label @class(['pl', 'murah' => $r->q->first()['courier'] === $k]) title="{{ $s['name'] }}"><input type="radio" class="sr" name="service[{{ $r->o->id }}]" value="{{ $s['id'] }}" data-rm="{{ $cost($s) }}" data-k="{{ $k }}" @checked($r->pick === $s['id']) @disabled(! $r->on)><x-tanda :c="$all[$k]" s="24" /><span><small>{{ __($all[$k]['name']) }}</small><b>{{ rm($cost($s)) }}</b></span></label>@else<span class="pl tiada" aria-hidden="true">-</span>@endif @endforeach</div>
        @else<p class="tiada-k"><x-ico n="amaran" s="18" />{{ __('No courier can take this order. Check the address, phone and COD amount.') }}</p>@endif
    </div>
    @endforeach
</section>
<div class="palang">
    <div class="kiraan">@foreach ($offer as $k)<span data-kira="{{ $k }}" hidden><x-tanda :c="$all[$k]" s="26" /><strong></strong></span>@endforeach</div>
    @if ($balance !== null)<div class="dompet" data-baki="{{ $balance }}"><small>{{ __('EasyParcel wallet') }}</small><strong>{{ rm($balance) }}</strong></div>@endif
    <div class="jum-b"><small data-bil-k="{{ __(':n parcels') }}">{{ __('Total') }}</small><strong data-jumlah-k>{{ rm($sum) }}</strong></div>
    <button class="bt h" data-tempah @disabled($can->isEmpty())><x-ico n="lori" /><span>{{ __('Book couriers') }}</span></button>
    @if ($balance !== null)<p class="nota-kos" data-kurang-baki hidden><x-ico n="amaran" s="18" /><span>{{ __('The wallet does not have enough money. Top it up at EasyParcel first.') }}</span></p>@endif
</div>
<p class="kelabu kaki">{{ __('Green is the lowest price for that order. Money is taken from your EasyParcel wallet, and COD prices include the COD fee.') }}</p>
</form>
@endif
</x-layout>
