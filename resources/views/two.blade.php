@php($kod = session('codes'))
@php($n = count($me->two_codes ?? []))
<x-layout :title="__('Two-step login')" at="account" :back="$must && ! $me->two_at ? null : route('account')">
@if ($kod)
<section class="kd dl-c">
    <div class="dl-a"><i><x-ico n="perisai" s="28" /></i><div><h2>{{ __('Save your backup codes now') }}</h2><p>{{ __('If your phone is lost, one of these lets you in. Each works once, and they are not shown again.') }}</p></div></div>
    <ol class="dl-g">@foreach ($kod as $k)<li>{{ $k }}</li>@endforeach</ol>
    <div class="tindak"><button type="button" class="bt" data-salin="{{ implode("\n", $kod) }}"><x-ico n="salin" /><span>{{ __('Copy') }}</span></button><a class="bt" download="{{ Str::slug(config('app.name')) }}-backup-codes.txt" href="data:text/plain;charset=utf-8,{{ rawurlencode(config('app.name')." ($me->email)\r\n\r\n".implode("\r\n", $kod)."\r\n") }}"><x-ico n="turun" />{{ __('Download') }}</a><a class="bt h" href="{{ $me->team->settings['two'] ?? false ? route('home') : route('two') }}"><x-ico n="ok" />{{ __('I have saved them') }}</a></div>
</section>
@elseif ($me->two_at)
<div class="g2 sama dl-n">
<section class="kd dl-h"><div class="dl-a"><i><x-ico n="perisai" s="28" /></i><div><h2>{{ __('Your account is protected') }}</h2><p>{{ __('On since :d. Logging in needs your password and a code from your phone.', ['d' => tarikh($me->two_at)]) }}</p></div></div>
    @if ($must)<p class="nota-kos"><x-ico n="kunci" s="18" /><span>{{ __('Your shop requires this for all staff.') }}</span></p>@else<button type="button" class="bt x" data-buka="p-mati"><x-ico n="silang" />{{ __('Turn off') }}</button>@endif</section>
<section class="kd"><div class="kh"><h2>{{ __('Backup codes') }}</h2><span class="st {{ $n > 2 ? 'b-ok' : 's-out' }}">{{ __(':n left', ['n' => $n]) }}</span></div>
    <p class="kelabu">{{ $n > 2 ? __('For when your phone is not with you.') : __('Almost used up. Make new ones before you need them.') }}</p>
    <button type="button" class="bt" data-buka="p-kod"><x-ico n="semula" />{{ __('Make new codes') }}</button></section>
</div>
<x-panel id="p-kod" :title="__('Make new codes')"><form method="post" action="{{ route('two.codes') }}">@csrf @method('put')<p>{{ __('The old codes stop working straight away.') }}</p><x-password name="current" :label="__('Current password')" /><div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="silang" />{{ __('Close') }}</button><button class="bt h"><x-ico n="semula" />{{ __('Make new codes') }}</button></div></form></x-panel>
@unless ($must)<x-panel id="p-mati" :title="__('Turn off two-step login?')"><form method="post" action="{{ route('two.off') }}">@csrf @method('delete')<p>{{ __('Anyone who knows your password will be able to log in.') }}</p><x-password name="current" id="current-2" :label="__('Current password')" /><div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="kiri" />{{ __('Keep it on') }}</button><button class="bt m"><x-ico n="silang" />{{ __('Turn off') }}</button></div></form></x-panel>@endunless
@else
<form method="post" action="{{ route('two.on') }}" class="kd dl-m">@csrf
    <div class="dl-a"><i><x-ico n="telefon" s="28" /></i><div><h2>{{ $must ? __('Your shop asks everyone to turn this on') : __('Protect your account with your phone') }}</h2><p>{{ __('After your password, you enter a 6-digit code from a free app. A stolen password alone is not enough.') }}</p></div></div>
    <ol class="dl-l">
        <li><strong>{{ __('Get an authenticator app') }}</strong><p>{{ __('Google Authenticator, Microsoft Authenticator or a similar app. All are free.') }}</p></li>
        <li><strong>{{ __('Add :app to it', ['app' => config('app.name')]) }}</strong><p class="dl-pc">{{ __('In the app, press + and scan this code.') }}</p><p class="dl-tp">{{ __('Press the button, or copy the key into the app.') }}</p>
            <div class="dl-q"><div role="img" aria-label="{{ __('QR code for the authenticator app') }}">{!! \App\Support\TwoStep::qr($uri) !!}</div><div><a class="bt dl-tp" href="{{ $uri }}"><x-ico n="sambung" />{{ __('Open in the app') }}</a><span class="dl-pc kelabu">{{ __('Cannot scan? Type this key:') }}</span><code>{{ trim(chunk_split($new, 4, ' ')) }}</code><button type="button" class="bt" data-salin="{{ $new }}"><x-ico n="salin" /><span>{{ __('Copy key') }}</span></button></div></div></li>
        <li><strong>{{ __('Confirm it works') }}</strong><div class="medan2"><label class="md">{{ __('6-digit code') }}<input class="dl-k" name="code" required inputmode="numeric" pattern="[0-9 ]{6,7}" maxlength="7" autocomplete="one-time-code" placeholder="000000"></label><x-password name="current" :label="__('Current password')" /></div><button class="bt h"><x-ico n="perisai" />{{ __('Turn on') }}</button></li>
    </ol>
</form>
@endif
</x-layout>
