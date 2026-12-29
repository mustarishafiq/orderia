@php
    $ok = $orders->filter(fn ($o) => isset($ways[$o->id]) && ! $ways[$o->id]['why']);
    $days = [];
    foreach ($ok as $o) {
        foreach (array_keys($ways[$o->id]['pickup']['slots'] ?? []) as $h) {
            $days[$h] = ($days[$h] ?? 0) + 1;
        }
    }
    ksort($days);
    $jemput = $ok->filter(fn ($o) => $ways[$o->id]['pickup'] || $ways[$o->id]['fixed'])->count();
    $hantar = $ok->filter(fn ($o) => $ways[$o->id]['drop'] || $ways[$o->id]['fixed'])->count();
    $ikut = $ok->filter(fn ($o) => $ways[$o->id]['fixed'])->map(fn ($o) => $o->channelInfo()['name'])->unique()->join(', ', ' '.__('and').' ');
    $how = old('how', $jemput ? 'pickup' : 'drop');
    $day = old('day', array_key_first($days));
@endphp
<x-layout :title="__('Arrange marketplace orders')" at="orders" tab="processing" :back="route('orders', ['tab' => 'processing'])">
@if ($done->isNotEmpty())
<section class="kd siap"><i><x-ico n="ok" s="24" /></i><div><h2>{{ trans_choice(':n order arranged|:n orders arranged', $done->count(), ['n' => $done->count()]) }}</h2><p class="kelabu">{{ ($w = $done->whereNull('tracking')->count()) ? trans_choice(':n order is still waiting for its tracking number.|:n orders are still waiting for their tracking numbers.', $w, ['n' => $w]) : __('Every order has its tracking number. Print the labels and pack.') }}</p></div>
    @if ($done->filter->hasLabel()->isNotEmpty())<form method="post" action="{{ route('shipments.labels') }}" target="_blank">@csrf @foreach ($done as $o)<input type="hidden" name="ids[]" value="{{ $o->id }}">@endforeach<button class="bt h" formtarget="_blank"><x-ico n="cetak" />{{ __('Print official labels') }}</button></form>@endif
    <a class="bt" href="{{ route('orders', ['tab' => 'processing']) }}"><x-ico n="order" />{{ __('Back to orders') }}</a></section>
@endif
@if ($why)
<section class="kd"><div class="kosong besar"><x-ico n="amaran" s="40" /><strong>{{ __('The marketplace is not available') }}</strong><p>{{ $why }}</p><a class="bt h" href="{{ route('market.ship') }}"><x-ico n="semula" />{{ __('Try again') }}</a></div></section>
@elseif ($orders->isNotEmpty())
<form method="post" class="gl" data-atur>@csrf
<section class="kd hala">
    <div class="hala-t"><h2>{{ $bad ? trans_choice(':n order not arranged yet|:n orders not arranged yet', $orders->count(), ['n' => $orders->count()]) : trans_choice(':n order to send|:n orders to send', $orders->count(), ['n' => $orders->count()]) }}</h2>
        <p class="kelabu">{{ $p['left'] ? __('Arrange these first. :n more are waiting.', ['n' => number_format($p['left'])]) : ($p['skip'] ? trans_choice(':n order left out: not from a marketplace, already arranged or needs attention.|:n orders left out: not from a marketplace, already arranged or need attention.', $p['skip'], ['n' => number_format($p['skip'])]) : __('Postage goes through the marketplace. Choose how the parcels leave your shop.')) }}</p></div>
    @if ($ok->isNotEmpty())
    <div class="cepat">
        @if ($jemput)<label><input type="radio" class="sr" name="how" value="pickup" @checked($how === 'pickup')><x-ico n="lori" /><span>{{ __('Courier collects') }}<strong>{{ trans_choice(':n order|:n orders', $jemput, ['n' => $jemput]) }}</strong></span></label>@endif
        @if ($hantar)<label><input type="radio" class="sr" name="how" value="drop" @checked($how === 'drop')><x-ico n="pin" /><span>{{ __('Drop off') }}<strong>{{ trans_choice(':n order|:n orders', $hantar, ['n' => $hantar]) }}</strong></span></label>@endif
    </div>
    @if ($days)<label class="md" data-hari @if ($how === 'drop') hidden @endif>{{ __('Pickup date') }}<select name="day">@foreach ($days as $h => $n)<option value="{{ $h }}" @selected($day === $h)>{{ tarikh(\Illuminate\Support\Carbon::parse($h)) }}{{ $n < $jemput ? ' ('.trans_choice(':n order|:n orders', $n, ['n' => $n]).')' : '' }}</option>@endforeach</select></label>@endif
    @endif
    @if ($ikut)<p class="nota-kos"><x-ico n="lori" s="18" /><span>{{ __('Collection for :m is set in Seller Center, whatever you choose here.', ['m' => $ikut]) }}</span></p>@endif
</section>
<section class="kd jadual-kd">
    @foreach ($orders as $o)
    @php $w = $ways[$o->id] ?? ['why' => null, 'pickup' => null, 'drop' => false, 'fixed' => false]; $e = $bad[$o->id] ?? $w['why']; @endphp
    <div class="tb tb-a" data-baris data-pickup="{{ $w['pickup'] || ($w['fixed'] && ! $w['why']) ? 1 : '' }}" data-drop="{{ $w['drop'] || ($w['fixed'] && ! $w['why']) ? 1 : '' }}">
        <div class="hi"><input type="checkbox" name="ids[]" value="{{ $o->id }}" aria-label="{{ __('Tick order #:n', ['n' => $o->number]) }}" @checked(! $w['why']) @disabled($w['why'])><x-pic :p="$o->items[0]?->product" :name="$o->items[0]?->name" s="46" />
            <div><strong>{{ $o->items[0]->name }}@if ($o->items->count() > 1) <span class="kelabu">+{{ $o->items->count() - 1 }}</span>@endif</strong><span class="kelabu"><a class="ln" href="{{ route('orders.show', $o) }}">#{{ $o->number }}</a> {{ $o->name }}, {{ $o->place() }}</span></div></div>
        <span class="nk"><x-tanda :c="$o->courierInfo()" s="28" /><span>{{ __($o->courierInfo()['name']) }}<small class="kelabu">{{ $o->channelInfo()['name'] }}</small></span></span>
        <span class="had">@if ($o->ship_by)<small>{{ __('Ship by') }}</small><strong @class(['turun' => $o->ship_by->lt(now()->addDay())])>{{ bila($o->ship_by) }}</strong>@endif</span>
        @if ($e)<p class="tiada-k"><x-ico n="amaran" s="18" />{{ $e }}</p>@endif
    </div>
    @endforeach
</section>
<div class="palang"><div class="kiraan"></div><div class="jum-b"><small>{{ __('Ticked') }}</small><strong data-bil-a="{{ __(':n orders') }}">{{ __(':n orders', ['n' => $ok->count()]) }}</strong></div><button class="bt h" data-hantar-a @disabled($ok->isEmpty())><x-ico n="lori" /><span>{{ __('Arrange shipment') }}</span></button></div>
</form>
@endif
</x-layout>
