<x-auth :title="__('Register your shop')" :sub="__('You will be the admin. Add products and staff after this.')">
<form method="post" class="borang">@csrf
    <label class="md">{{ __('Shop name') }}<input name="team" required maxlength="80" autocomplete="organization" value="{{ old('team') }}"></label>
    <label class="md">{{ __('Your name') }}<input name="name" required maxlength="80" autocomplete="name" value="{{ old('name') }}"></label>
    <label class="md">{{ __('E-mail') }}<input type="email" name="email" required autocomplete="username" value="{{ old('email') }}"></label>
    <x-password new />
    <button class="bt h besar"><x-ico n="ok" />{{ __('Register') }}</button>
</form>
<p class="kelabu">{{ __('Already have an account?') }} <a class="ln" href="{{ route('login') }}">{{ __('Log in') }}</a></p>
</x-auth>
