@php
    use App\Support\Courier\EasyParcel;
    $demo = EasyParcel::demo();
    $ok = $link && ! $link->broken_at;
@endphp
<x-layout :title="__('Courier booking')" at="settings" :back="route('settings')">
<div class="g2 sama">
<div class="gl">
<section class="kd"><h2>{{ __('EasyParcel account') }}</h2>
    <p class="kelabu">{{ __('One EasyParcel account covers J&T, Pos Laju, Ninja Van, SPX and DHL. You pay from your own EasyParcel wallet.') }}</p>
    @if (! $link)
    <div class="sambung"><i class="ikon-b"><x-ico n="sambung" s="22" /></i><div><strong>{{ __('Not connected') }}</strong><p class="kelabu">{{ $demo ? __('Trial mode uses sample prices. No money is spent and no courier comes.') : (EasyParcel::configured() ? __('You will log in at EasyParcel, then come back here.') : __('The EasyParcel app keys are not set on this server yet. See the README.')) }}</p></div></div>
    @if (EasyParcel::configured())<form method="post" action="{{ route('courier.connect') }}">@csrf<button class="bt h"><x-ico n="sambung" />{{ $demo ? __('Start trial mode') : __('Connect EasyParcel') }}</button></form>@endif
    @else
    <div class="sambung {{ $ok ? 'hidup' : 'putus' }}"><i class="ikon-b"><x-ico :n="$ok ? 'ok' : 'amaran'" s="22" /></i><div><strong>{{ ! $ok ? __('Connection expired') : ($link->demo ? __('Trial mode') : __('Connected')) }}</strong><p class="kelabu">{{ ! $ok ? __('Connect again to keep booking couriers.') : ($link->demo ? __('Sample prices. No money is spent and no courier comes.') : __('Since :d', ['d' => tarikh($link->created_at)])) }}</p></div>
        @if ($balance !== null)<div class="hujung"><small class="kelabu">{{ __('Wallet balance') }}</small><strong class="besar-n">{{ rm($balance) }}</strong></div>@endif</div>
    @if ($why)<p class="nota-kos"><x-ico n="amaran" s="18" /><span>{{ $why }}</span></p>@endif
    <div class="tindak">@if (! $ok && EasyParcel::configured())<form method="post" action="{{ route('courier.connect') }}">@csrf<button class="bt h"><x-ico n="sambung" />{{ __('Connect again') }}</button></form>@endif<button type="button" class="bt x" data-buka="p-putus"><x-ico n="silang" />{{ __('Disconnect') }}</button></div>
    @endif
</section>
<section class="kd"><h2>{{ __('How booking works') }}</h2>
    <ol class="cara">
        <li><i><x-ico n="order" /></i><div><strong>{{ __('Tick the orders') }}</strong><span class="kelabu">{{ __('Up to 100 at a time, from New orders, Processing or Waiting pickup.') }}</span></div></li>
        <li><i><x-ico n="duit" /></i><div><strong>{{ __('Compare prices and book') }}</strong><span class="kelabu">{{ __('Each order shows the couriers that can collect it, cheapest first.') }}</span></div></li>
        <li><i><x-ico n="cetak" /></i><div><strong>{{ __('Print the courier labels') }}</strong><span class="kelabu">{{ __('Tracking numbers are filled in for you.') }}</span></div></li>
        <li><i><x-ico n="lori" /></i><div><strong>{{ __('Orders move by themselves') }}</strong><span class="kelabu">{{ __('Shipped when the courier collects the parcel, delivered when it arrives.') }}</span></div></li>
    </ol>
</section>
</div>
<form method="post" class="kd">@csrf @method('put')
    <h2>{{ $gudang ? __('Pickup address of :w', ['w' => $w->name]) : __('Pickup address') }}</h2><p class="kelabu">{{ __('Where the courier collects your parcels.') }} @if ($gudang)<a class="ln" href="{{ route('warehouses') }}">{{ __('Change the other addresses in Warehouses') }}</a>@endif</p>
    <div class="medan2"><x-alamat :c="(object) ($w->only(['address', 'postcode', 'city', 'state']) + ['name' => $w->contact ?? $team->name, 'phone' => $w->phone ?? $team->phone])" :email="false" /></div>
    <h2 class="jarak">{{ __('Usual parcel') }}</h2><p class="kelabu">{{ __('The weight is used for products without their own weight.') }}</p>
    <div class="medan2 empat">
        <label class="md">{{ __('Weight per unit (g)') }}<input name="grams" type="number" min="10" max="30000" required inputmode="numeric" value="{{ old('grams', $p['grams'] ?? 300) }}"></label>
        <label class="md">{{ __('Length (cm)') }}<input name="length" type="number" min="1" max="150" required inputmode="numeric" value="{{ old('length', $p['length'] ?? 25) }}"></label>
        <label class="md">{{ __('Width (cm)') }}<input name="width" type="number" min="1" max="150" required inputmode="numeric" value="{{ old('width', $p['width'] ?? 18) }}"></label>
        <label class="md">{{ __('Height (cm)') }}<input name="height" type="number" min="1" max="150" required inputmode="numeric" value="{{ old('height', $p['height'] ?? 10) }}"></label>
    </div>
    <button class="bt h"><x-ico n="ok" />{{ __('Save address') }}</button>
</form>
</div>
@if ($link)
<x-panel id="p-putus" :title="__('Disconnect EasyParcel?')"><form method="post" action="{{ route('courier.off') }}">@csrf @method('delete')
    <p>{{ __('Parcels already booked stay booked, but their progress stops updating here.') }}</p>
    <div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="kiri" />{{ __('Stay connected') }}</button><button class="bt m"><x-ico n="silang" />{{ __('Disconnect') }}</button></div></form></x-panel>
@endif
</x-layout>
