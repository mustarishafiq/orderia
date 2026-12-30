<x-auth :title="__('Register your shop')" :sub="$days ? trans_choice('Free for :n day. No card needed.|Free for :n days. No card needed.', $days, ['n' => $days]) : __('You will be the admin. Add products and staff after this.')">
<form method="post" class="borang">@csrf
    @if ($plan)<input type="hidden" name="plan" value="{{ $plan->id }}"><p class="la-w"><x-ico n="mahkota" /><span>{{ __('You picked the :p plan. Pay later, once the trial suits you.', ['p' => $plan->name]) }}</span></p>@endif
    <label class="md">{{ __('Shop name') }}<input name="team" required maxlength="80" autocomplete="organization" value="{{ old('team') }}"></label>
    <label class="md">{{ __('Your name') }}<input name="name" required maxlength="80" autocomplete="name" value="{{ old('name') }}"></label>
    @if ($days !== null)<label class="md"><span>{{ __('Phone') }} <small>{{ __('(optional)') }}</small></span><input name="phone" type="tel" maxlength="20" autocomplete="tel" value="{{ nomborTelefon(old('phone')) }}"></label>@endif
    <label class="md">{{ __('E-mail') }}<input type="email" name="email" required autocomplete="username" value="{{ old('email') }}"></label>
    <x-password new />
    <button class="bt h besar"><x-ico n="ok" />{{ __('Register') }}</button>
</form>
<p class="kelabu">{{ __('Already have an account?') }} <a class="ln" href="{{ route('login') }}">{{ __('Log in') }}</a></p>
</x-auth>
