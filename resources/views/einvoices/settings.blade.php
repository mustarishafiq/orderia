@php($v = fn ($k) => old($k, $l->$k))
@php($on = $l->mode)
<x-layout :title="__('e-Invoice')" at="settings" :back="route('settings')">
<div class="g2 ei-g2">
<form method="post" class="kd">@csrf @method('put')
    <h2>{{ __('Tax details of the shop') }}</h2><p class="kelabu">{{ __('Exactly as registered with LHDN. Printed on every e-Invoice.') }}</p>
    <div class="medan2">
        <label class="md pj">{{ __('Registered name') }}<input name="name" required maxlength="150" value="{{ $v('name') }}"></label>
        <label class="md">{{ __('TIN of the business') }}<input name="tin" required maxlength="16" autocapitalize="characters" autocomplete="off" placeholder="C12345678900" value="{{ $v('tin') }}"></label>
        <label class="md"><span>{{ __('SST number') }} <small>{{ __('(optional)') }}</small></span><input name="sst" maxlength="35" autocomplete="off" value="{{ $v('sst') }}"></label>
        <label class="md pj-f">{{ __('Registered with') }}<select name="id_type"><option value="BRN" @selected($v('id_type') === 'BRN')>{{ __('SSM number (12 digits)') }}</option><option value="NRIC" @selected($v('id_type') === 'NRIC')>MyKad</option></select></label>
        <label class="md pj-f">{{ __('Number') }}<input name="id_no" required maxlength="20" inputmode="numeric" autocomplete="off" placeholder="202001234567" value="{{ $v('id_no') }}"></label>
        <label class="md pj"><span>{{ __('Business code (MSIC)') }} <small>{{ $l->exists && $l->activity ? $l->activity : __('47912 is for selling online') }}</small></span><input name="msic" required list="msic" maxlength="5" inputmode="numeric" pattern="[0-9]{5}" autocomplete="off" value="{{ $v('msic') }}"><datalist id="msic">@foreach ($msic as $k => $n)<option value="{{ $k }}">{{ $n }}</option>@endforeach</datalist></label>
        <label class="md pj">{{ __('Address') }}<input name="address" required maxlength="300" value="{{ $v('address') }}"></label>
        <label class="md">{{ __('Postcode') }}<input name="postcode" required inputmode="numeric" pattern="[0-9]{5}" maxlength="5" value="{{ $v('postcode') }}"></label>
        <label class="md">{{ __('City') }}<input name="city" required maxlength="50" value="{{ $v('city') }}"></label>
        <label class="md pj">{{ __('State') }}<select name="state" required><option value="">{{ __('Choose a state') }}</option>@foreach (config('orderia.states') as $s)<option @selected($v('state') === $s)>{{ $s }}</option>@endforeach</select></label>
        <label class="md penuh-k">{{ __('Phone') }}<input name="phone" type="tel" required maxlength="20" value="{{ nomborTelefon($v('phone')) }}"></label>
        <label class="md penuh-k"><span>{{ __('Email') }} <small>{{ __('(optional)') }}</small></span><input name="email" type="email" maxlength="190" value="{{ $v('email') }}"></label>
        <label class="md pj"><span>{{ __('Count sales from') }} <small>{{ __('earlier sales are left out') }}</small></span><input name="since" type="date" required value="{{ old('since', $l->since?->format('Y-m-d')) }}"></label>
    </div>
    <label class="suis ei-auto"><input type="checkbox" role="switch" name="auto" value="1" @checked($errors->any() ? old('auto') : $l->auto)><span>{{ __('Send by itself') }}<small>{{ __('The monthly e-Invoice on the 3rd, and a note for each refund.') }}</small></span></label>
    <button class="bt h"><x-ico n="ok" />{{ __('Save') }}</button>
</form>
<div class="gl">
<section class="kd"><h2>{{ __('MyInvois account') }}</h2>
    <div class="sambung {{ $on ? ($l->broken_at ? 'putus' : 'hidup') : '' }}"><i class="ikon-b"><x-ico :n="$on ? ($l->broken_at ? 'amaran' : 'ok') : 'sambung'" s="22" /></i><div><strong>{{ $l->broken_at ? __('Connection expired') : $l->modeName() }}</strong><p class="kelabu">{{ match (true) { ! $on => $demo ? __('Trial mode shows how it works. Nothing is sent to LHDN.') : __('You need a client ID and secret from the MyInvois portal.'), (bool) $l->broken_at => __('LHDN did not accept the client ID or secret.'), $on === 'demo' => __('Nothing is sent to LHDN.'), $on === 'sandbox' => __('For testing. These are not real e-Invoices.'), default => __('Since :d', ['d' => tarikh($l->checked_at ?? $l->updated_at)]) } }}</p></div></div>
    <div class="tindak">
        @if ($demo)@if (! $on)<form method="post">@csrf<button class="bt h" @disabled(! $l->exists || ! $l->ready())><x-ico n="main" />{{ __('Start trial mode') }}</button></form>@endif
        @else<button type="button" @class(['bt', 'h' => ! $on || $l->broken_at]) data-buka="p-sambung" @disabled(! $l->exists || ! $l->ready())><x-ico n="sambung" />{{ $on ? __('Change account') : __('Connect MyInvois') }}</button>@endif
        @if ($on)<button type="button" class="bt x" data-buka="p-putus"><x-ico n="silang" />{{ __('Disconnect') }}</button>@endif</div>
    @if (! $l->exists || ! $l->ready())<p class="kelabu jarak-a">{{ __('Fill in and save the tax details first.') }}</p>@endif
</section>
@if ($on)<section class="kd"><h2>{{ __('Buyers ask by themselves') }}</h2>
    <form method="post" action="{{ route('einvoice.ask') }}" class="ei-minta">@csrf @method('put')
        <label class="suis"><input type="checkbox" role="switch" name="ask" value="1" @checked($l->ask)><span>{{ __('Open the request page') }}<small>{{ __('A QR code is printed on every packing label. Buyers scan it and fill in their own details.') }}</small></span></label>
        <label class="suis"><input type="checkbox" role="switch" name="ask_auto" value="1" @checked($l->ask_auto)><span>{{ __('Send without checking first') }}<small>{{ __('Goes to LHDN as soon as the order is paid.') }}</small></span></label>
        <button class="bt h"><x-ico n="ok" />{{ __('Save') }}</button></form>
    @php($tahu = \App\Support\BuyerDesk::plan(auth()->user()->team))
    <div class="ei-b ei-tahu"><a href="{{ route('notices') }}"><span><strong>{{ __('Tell buyers the result') }}</strong><small>{{ isset($tahu['taxready'], $tahu['taxfix']) ? __('Sent by :ch by itself.', ['ch' => implode(__(' and '), array_map(fn ($c) => \App\Models\Message::CHANNELS[$c]['name'], array_unique(array_merge($tahu['taxready'], $tahu['taxfix']))))]) : __('Turn on both e-Invoice messages to tell them by WhatsApp or email.') }}</small></span><x-ico n="kanan" /></a></div>
    @if ($url)<div class="jemput"><div><strong>{{ __('Request page of your shop') }}</strong><p class="kelabu">{{ __('Put it in your WhatsApp replies or on the counter.') }}</p></div>
        <div class="salin-m"><input readonly value="{{ $url }}" aria-label="{{ __('Request page of your shop') }}"><button type="button" data-salin="{{ $url }}" title="{{ __('Copy') }}"><x-ico n="salin" /><span class="sr">{{ __('Copy') }}</span></button></div>
        <div class="ei-dua"><a class="bt" href="{{ $url }}" target="_blank"><x-ico n="mata" />{{ __('Open') }}</a><a class="bt" href="{{ route('einvoice.poster') }}" target="_blank"><x-ico n="cetak" />{{ __('Print poster') }}</a></div></div>@endif
</section>@endif
<section class="kd"><h2>{{ __('What goes to LHDN') }}</h2>
    <ol class="cara">
        <li><i><x-ico n="kalendar" /></i><div><strong>{{ __('One e-Invoice a month') }}</strong><span class="kelabu">{{ __('For every sale where the buyer did not ask for one.') }}</span></div></li>
        <li><i><x-ico n="orang" /></i><div><strong>{{ __('One for each buyer who asks') }}</strong><span class="kelabu">{{ __('From the order page, or filled in by the buyer.') }}</span></div></li>
        <li><i><x-ico n="kedai" /></i><div><strong>{{ __('Not marketplace orders') }}</strong><span class="kelabu">{{ __('Shopee, TikTok Shop and Lazada issue the e-Invoices for their own orders.') }}</span></div></li>
    </ol>
    <p class="nota-kos"><x-ico n="amaran" s="18" /><span>{{ __('Amounts are sent without SST. Do not use this yet if your shop charges SST.') }}</span></p>
</section>
</div>
</div>
@if (! $demo && $l->exists)
<x-panel id="p-sambung" :title="__('Connect MyInvois')"><form method="post" autocomplete="off">@csrf
    <p class="kelabu">{{ __('In the MyInvois portal, open your taxpayer profile, choose Register ERP, then copy the client ID and secret here.') }}</p>
    <label class="md">{{ __('System') }}<select name="mode"><option value="production" @selected(old('mode', $on) !== 'sandbox')>{{ __('Real MyInvois') }}</option><option value="sandbox" @selected(old('mode', $on) === 'sandbox')>{{ __('LHDN test system') }}</option></select></label>
    <label class="md">Client ID<input name="client_id" required maxlength="200" autocomplete="off" spellcheck="false" value="{{ old('client_id') }}"></label>
    <label class="md">Client secret<input name="client_secret" type="password" required maxlength="200" autocomplete="new-password"></label>
    <div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="silang" />{{ __('Close') }}</button><button class="bt h"><x-ico n="sambung" />{{ __('Connect') }}</button></div></form></x-panel>
@endif
@if ($on)<x-panel id="p-putus" :title="__('Disconnect MyInvois?')"><form method="post">@csrf @method('delete')<p>{{ __('No more e-Invoices are sent. The ones already sent stay valid at LHDN.') }}</p><div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="kiri" />{{ __('Stay connected') }}</button><button class="bt m"><x-ico n="silang" />{{ __('Disconnect') }}</button></div></form></x-panel>@endif
</x-layout>
