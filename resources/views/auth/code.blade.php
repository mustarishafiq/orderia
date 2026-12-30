<x-auth :title="$backup ? __('Backup code') : __('Enter the code')" :sub="$backup ? __('Enter one of the codes you saved when you turned on two-step login. Each code works once.') : __('Open the authenticator app on your phone and enter the 6 digits shown for :app.', ['app' => config('app.name')])">
<form method="post" action="{{ route('login.code') }}" class="borang">@csrf @if ($backup)<input type="hidden" name="backup" value="1">@endif
    @if ($backup)<label class="md">{{ __('Backup code') }}<input class="dl-k dl-s" name="code" required autofocus maxlength="20" autocomplete="off" autocapitalize="none" spellcheck="false" placeholder="xxxxx-xxxxx"></label>
    @else<label class="md">{{ __('6-digit code') }}<input class="dl-k" name="code" required autofocus inputmode="numeric" pattern="[0-9 ]{6,7}" maxlength="7" autocomplete="one-time-code" placeholder="000000" data-enam></label>@endif
    <button class="bt h besar"><x-ico n="keluar" />{{ __('Log in') }}</button>
    <a class="ln" href="{{ route('login.code', $backup ? [] : ['backup' => 1]) }}">{{ $backup ? __('Use the code from the app') : __('Phone not with you? Use a backup code') }}</a>
</form>
<p class="kelabu">{{ __('Not your account?') }} <a class="ln" href="{{ route('login') }}">{{ __('Log in again') }}</a></p>
</x-auth>
