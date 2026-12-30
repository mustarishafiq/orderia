@php
    use App\Models\GatewayLink;
    $ok = $l && ! $l->broken_at;
@endphp
<x-layout :title="__('Subscriptions')" at="owner">
<x-pemilik-tab t="owner.settings" />
<div class="g2 sama">
<div class="gl">
<section class="kd"><div class="sambung la-sb {{ $o->on ? 'hidup' : '' }}"><i class="ikon-b"><x-ico :n="$o->on ? 'ok' : 'mahkota'" s="22" /></i><div><strong>{{ $o->on ? __('Subscriptions are on') : __('Subscriptions are off') }}</strong><p class="kelabu">{{ $o->on ? __('New shops start with a free trial, then choose a plan.') : __('Every shop is free with no limits.') }}</p></div><button type="button" class="bt {{ $o->on ? '' : 'h' }}" data-buka="p-kuasa"><x-ico :n="$o->on ? 'silang' : 'main'" />{{ $o->on ? __('Turn off') : __('Turn on') }}</button></div>
    @if ($o->on)<div class="la-u"><strong>{{ __('Page with your prices') }}</strong><div class="salin-m"><input readonly value="{{ route('pricing') }}" aria-label="{{ __('Page with your prices') }}"><button type="button" data-salin="{{ route('pricing') }}" title="{{ __('Copy') }}"><x-ico n="salin" /><span class="sr">{{ __('Copy') }}</span></button></div></div>@endif</section>
<section class="kd"><h2>{{ __('Online payment') }}</h2><p class="kelabu">{{ __('Shops pay into your own Billplz or CHIP account.') }}</p>
    @if ($l)
    <div class="sambung {{ $ok ? 'hidup' : 'putus' }}"><i class="ikon-b"><x-ico :n="$ok ? 'ok' : 'amaran'" s="22" /></i><div><strong>{{ $l->demo ? __('Trial mode') : $l->name() }}</strong><p class="kelabu">{{ ! $ok ? $l->failed : ($l->demo ? __('Shops pay at a sample bank. No money moves.') : ($l->test ? __('Test mode. Only you can pay with it.') : __('Connected'))) }}</p></div></div>
    @if ($l->sign_bad_at && $ok)<p class="nota-kos"><x-ico n="amaran" s="18" /><span>{{ __('A payment notice did not match the X Signature key. Payments still come in, but slower. Copy the key again.') }}</span></p>
    @elseif (! $l->demo && ! $hook)<p class="nota-kos"><x-ico n="amaran" s="18" /><span>{{ __('Orderia is not on a public https address yet, so payments are checked every few minutes instead of at once.') }}</span></p>@endif
    <div class="tindak">@if (! $l->demo)<button type="button" class="bt" data-buka="p-{{ $l->kind }}"><x-ico n="semula" />{{ __('Change keys') }}</button>@endif<form method="post" action="{{ route('owner.gateway') }}">@csrf @method('delete')<button class="bt x"><x-ico n="silang" />{{ __('Disconnect') }}</button></form></div>
    @endif
    @if (! $l || $l->demo)<div class="by-g">@foreach (GatewayLink::KINDS as $k => $g)<div><x-tanda :c="$g" s="46" /><div><strong>{{ $g['name'] }}</strong><span class="kelabu">{{ $k === 'chip' ? __('Online banking, card, DuitNow QR and e-wallet') : __('Online banking, card and e-wallet') }}</span></div><button type="button" class="bt l" data-buka="p-{{ $k }}"><x-ico n="sambung" />{{ __('Connect') }}</button></div>@endforeach</div>
    @if ($demo && ! $l)<form method="post" action="{{ route('owner.gateway') }}">@csrf<div class="by-cuba"><div><strong>{{ __('Just want to look?') }}</strong><span class="kelabu">{{ __('Try it with a sample bank. No account needed.') }}</span></div><button class="bt" name="kind" value="demo"><x-ico n="mata" />{{ __('Try it') }}</button></div></form>@endif @endif
</section>
</div>
<form method="post" class="gl">@csrf @method('put')
<section class="kd"><h2>{{ __('Free trial and grace') }}</h2><div class="medan2">
    <label class="md">{{ __('Free trial (days)') }}<input name="trial_days" type="number" min="0" max="365" required inputmode="numeric" value="{{ old('trial_days', $o->trial_days) }}"></label>
    <label class="md">{{ __('Grace after a plan ends (days)') }}<input name="grace_days" type="number" min="0" max="60" required inputmode="numeric" value="{{ old('grace_days', $o->grace_days) }}"></label></div></section>
<section class="kd"><h2>{{ __('Your business') }}</h2><p class="kelabu">{{ __('Shown on receipts, and used when shops contact you.') }}</p><div class="medan2">
    <label class="md pj">{{ __('Business name') }}<input name="name" maxlength="120" value="{{ old('name', $o->name) }}"></label>
    <label class="md">{{ __('Registration number') }}<input name="reg_no" maxlength="60" value="{{ old('reg_no', $o->reg_no) }}"></label>
    <label class="md">WhatsApp<input name="phone" type="tel" maxlength="20" value="{{ nomborTelefon(old('phone', $o->phone)) }}"></label>
    <label class="md pj">{{ __('E-mail') }}<input name="email" type="email" maxlength="190" value="{{ old('email', $o->email) }}"></label>
    <label class="md pj">{{ __('Address') }}<input name="address" maxlength="300" value="{{ old('address', $o->address) }}"></label></div></section>
<section class="kd"><h2>{{ __('Bank transfer') }}</h2><p class="kelabu">{{ __('Leave it empty to take online payment only.') }}</p><div class="medan2">
    <label class="md">{{ __('Bank') }}<input name="bank_name" maxlength="60" value="{{ old('bank_name', $o->bank_name) }}"></label>
    <label class="md">{{ __('Account number') }}<input name="bank_account" maxlength="40" inputmode="numeric" value="{{ old('bank_account', $o->bank_account) }}"></label>
    <label class="md pj">{{ __('Account holder') }}<input name="bank_holder" maxlength="120" value="{{ old('bank_holder', $o->bank_holder) }}"></label></div>
    <button class="bt h la-si"><x-ico n="ok" />{{ __('Save settings') }}</button></section>
</form>
</div>
<x-gerbang-panel :l="$l" :action="route('owner.gateway')" />
<x-panel id="p-kuasa" :title="$o->on ? __('Turn off subscriptions?') : __('Turn on subscriptions?')"><form method="post" action="{{ route('owner.power') }}">@csrf<p>{{ $o->on ? __('Every shop becomes free with no limits. Time already paid for is kept if you turn it on again.') : trans_choice('Shops that register from now on get a free trial. The :n shop you already have stays free until you change its terms.|Shops that register from now on get a free trial. The :n shops you already have stay free until you change their terms.', $free, ['n' => $free]) }}</p><div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="kiri" />{{ __('Back') }}</button><button class="bt {{ $o->on ? 'm' : 'h' }}"><x-ico :n="$o->on ? 'silang' : 'main'" />{{ $o->on ? __('Turn off') : __('Turn on') }}</button></div></form></x-panel>
</x-layout>
