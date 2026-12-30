@php
    use App\Models\GatewayLink;
    $ok = $l && ! $l->broken_at;
    $jam = fn ($h) => $h === 0 ? __('Never, I cancel them myself') : ($h < 24 ? trans_choice(':n hour|:n hours', $h, ['n' => $h]) : trans_choice(':n day|:n days', intdiv($h, 24), ['n' => intdiv($h, 24)]));
    $tahu = ['billplz' => __('Online banking, card and e-wallet'), 'chip' => __('Online banking, card, DuitNow QR and e-wallet')];
    $gagal = old('kind');
@endphp
<x-layout :title="__('Online payment')" at="settings" :back="route('settings')">
<div class="g2 sama">
<div class="gl">
<section class="kd"><h2>{{ __('Your payment account') }}</h2>
    <p class="kelabu">{{ __('Money goes straight to your own Billplz or CHIP account, never through Orderia.') }}</p>
    @if ($l)
    <div class="sambung {{ $ok ? 'hidup' : 'putus' }}"><i class="ikon-b"><x-ico :n="$ok ? 'ok' : 'amaran'" s="22" /></i><div><strong>{{ $l->demo ? __('Trial mode') : $l->name() }}</strong><p class="kelabu">{{ ! $ok ? $l->failed : ($l->demo ? __('Buyers pay at a sample bank. No money moves.') : ($l->test ? __('Test mode. Only you and your staff can pay with it.') : __('Buyers can pay since :d', ['d' => tarikh($l->created_at)]))) }}</p></div></div>
    @if ($l->sign_bad_at && $ok)<p class="nota-kos"><x-ico n="amaran" s="18" /><span>{{ __('A payment notice did not match the X Signature key. Payments still come in, but slower. Copy the key again.') }}</span></p>
    @elseif (! $l->demo && ! $hook)<p class="nota-kos"><x-ico n="amaran" s="18" /><span>{{ __('Orderia is not on a public https address yet, so payments are checked every few minutes instead of at once.') }}</span></p>@endif
    <div class="tindak">@if (! $l->demo)<button type="button" @class(['bt', 'h' => ! $ok]) data-buka="p-{{ $l->kind }}"><x-ico n="semula" />{{ __('Change keys') }}</button>@endif<button type="button" class="bt x" data-buka="p-putus"><x-ico n="silang" />{{ __('Disconnect') }}</button></div>
    @endif
    @if (! $l || $l->demo)
    <div class="by-g">@foreach (GatewayLink::KINDS as $k => $g)<div><x-tanda :c="$g" s="46" /><div><strong>{{ $g['name'] }}</strong><span class="kelabu">{{ $tahu[$k] }}</span></div><button type="button" class="bt l" data-buka="p-{{ $k }}"><x-ico n="sambung" />{{ __('Connect') }}</button></div>@endforeach</div>
    @if ($demo && ! $l)<form method="post">@csrf<div class="by-cuba"><div><strong>{{ __('Just want to look?') }}</strong><span class="kelabu">{{ __('Try it with a sample bank. No account needed.') }}</span></div><button class="bt" name="kind" value="demo"><x-ico n="mata" />{{ __('Try it') }}</button></div></form>@endif
    @endif
</section>
@if (! $l)
</div>
@endif
<section class="kd"><h2>{{ __('How it works') }}</h2>
    <ol class="cara">
        <li><i><x-ico n="hantar" /></i><div><strong>{{ __('The buyer gets a payment link') }}</strong><span class="kelabu">{{ __('By itself in the online shop, or from you for WhatsApp orders.') }}</span></div></li>
        <li><i><x-ico n="kad" /></i><div><strong>{{ __('They pay by bank, card or e-wallet') }}</strong><span class="kelabu">{{ __('On the page of Billplz or CHIP, not in Orderia.') }}</span></div></li>
        <li><i><x-ico n="ok" /></i><div><strong>{{ __('The order is confirmed by itself') }}</strong><span class="kelabu">{{ __('It moves to New orders, ready to be packed.') }}</span></div></li>
        <li><i><x-ico n="pulang" /></i><div><strong>{{ __('Refunds stay with you') }}</strong><span class="kelabu">{{ __('Refund in your Billplz or CHIP account, then mark it here.') }}</span></div></li>
    </ol>
</section>
@if ($l)
</div>
<form method="post" class="kd">@csrf @method('put')
    <h2>{{ __('How it is used') }}</h2>
    @if ($f)<label class="suis by-u"><input type="checkbox" role="switch" name="online" value="1" @checked($f->online)><span>{{ __('Offer it in the online shop') }}<small>{{ __('Buyers pay right after they place the order.') }}</small></span></label>@endif
    <label class="md by-h">{{ __('Cancel unpaid orders after') }}<select name="hours">@foreach (GatewayLink::HOURS as $h)<option value="{{ $h }}" @selected((int) old('hours', $l->hours) === $h)>{{ $jam($h) }}</option>@endforeach</select><small class="kelabu">{{ __('The stock goes back on sale. Orderia asks :g first, so a paid order is never cancelled.', ['g' => $l->name()]) }}</small></label>
    <button class="bt h"><x-ico n="ok" />{{ __('Save') }}</button></form>
@endif
</div>
@foreach (GatewayLink::KINDS as $k => $g)
@php($ini = $gagal === $k)
<x-panel id="p-{{ $k }}" :title="__('Connect :g', ['g' => $g['name']])"><form method="post" autocomplete="off">@csrf<input type="hidden" name="kind" value="{{ $k }}">
    <p class="kelabu">{{ $k === 'billplz' ? __('In Billplz, open Settings and copy the secret key and X Signature key. The collection ID is in Billing.') : __('In CHIP Collect, open Developers. Copy the brand ID and create a key.') }}</p>
    <label class="md">{{ __('Mode') }}<select name="mode"><option value="live" @selected(! ($ini ? old('mode') === 'test' : $l?->kind === $k && $l->test && ! $l->demo))>{{ __('Real payments') }}</option><option value="test" @selected($ini ? old('mode') === 'test' : $l?->kind === $k && $l->test && ! $l->demo)>{{ $k === 'billplz' ? __('Test account (Billplz Sandbox)') : __('Test key') }}</option></select></label>
    <label class="md">{{ $k === 'billplz' ? __('Collection ID') : __('Brand ID') }}<input name="account" required maxlength="80" autocomplete="off" autocapitalize="none" spellcheck="false" value="{{ $ini ? old('account') : ($l?->kind === $k ? $l->account : '') }}"></label>
    <label class="md">{{ __('Secret key') }}<input name="secret" type="password" required maxlength="300" autocomplete="new-password"></label>
    @if ($k === 'billplz')<label class="md">{{ __('X Signature key') }}<input name="sign" type="password" required maxlength="300" autocomplete="new-password"></label>@endif
    <div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="silang" />{{ __('Close') }}</button><button class="bt h"><x-ico n="sambung" />{{ __('Connect') }}</button></div></form></x-panel>
@endforeach
@if ($l)<x-panel id="p-putus" :title="__('Stop online payment?')"><form method="post">@csrf @method('delete')<p>{{ $tunggu ? trans_choice(':n buyer has an open payment page. It will be closed, unless the money is already in.|:n buyers have an open payment page. They will be closed, unless the money is already in.', $tunggu, ['n' => $tunggu]) : __('Buyers can no longer pay online. Past payments stay in the list.') }}</p><div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="kiri" />{{ __('Stay connected') }}</button><button class="bt m"><x-ico n="silang" />{{ __('Disconnect') }}</button></div></form></x-panel>@endif
</x-layout>
