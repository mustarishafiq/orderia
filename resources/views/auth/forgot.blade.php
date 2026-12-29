<x-auth :title="__('Forgot password')" :sub="__('We will send a link to your e-mail. Staff can also ask their admin for a link.')">
<form method="post" class="borang">@csrf
    <label class="md">{{ __('E-mail') }}<input type="email" name="email" required autocomplete="username" value="{{ old('email') }}"></label>
    <button class="bt h besar"><x-ico n="kanan" />{{ __('Send link') }}</button>
</form>
<p class="kelabu">{{ __('Remembered it?') }} <a class="ln" href="{{ route('login') }}">{{ __('Log in') }}</a></p>
</x-auth>
