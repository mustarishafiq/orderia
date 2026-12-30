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
        <label class="md">{{ __('Phone') }}<input name="phone" type="tel" required maxlength="20" value="{{ nomborTelefon($v('phone')) }}"></label>
        <label class="md"><span>{{ __('Email') }} <small>{{ __('(optional)') }}</small></span><input name="email" type="email" maxlength="190" value="{{ $v('email') }}"></label>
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
<section class="kd"><h2>{{ __('What goes to LHDN') }}</h2>
    <ol class="cara">
        <li><i><x-ico n="kalendar" /></i><div><strong>{{ __('One e-Invoice a month') }}</strong><span class="kelabu">{{ __('For every sale where the buyer did not ask for one.') }}</span></div></li>
        <li><i><x-ico n="orang" /></i><div><strong>{{ __('One for each buyer who asks') }}</strong><span class="kelabu">{{ __('Make it from the order page before the month ends.') }}</span></div></li>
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
