<x-auth :title="__('Log in')" :sub="__('All your orders, stock and parcels in one place.')">
<form method="post" class="borang">@csrf
    <label class="md">{{ __('E-mail') }}<input type="email" name="email" required autofocus autocomplete="username" value="{{ old('email') }}"></label>
    <x-password />
    <button class="bt h besar"><x-ico n="keluar" />{{ __('Log in') }}</button>
    <a class="ln" href="{{ route('password.request') }}">{{ __('Forgot password?') }}</a>
</form>
<p class="kelabu">{{ __('No shop yet?') }} <a class="ln" href="{{ route('register') }}">{{ __('Register your shop') }}</a>@if (\App\Models\Platform::running()) {{ __('or') }} <a class="ln" href="{{ route('pricing') }}">{{ __('see the plans') }}</a>@endif</p>
</x-auth>
