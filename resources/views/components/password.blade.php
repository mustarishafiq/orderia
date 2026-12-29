@props(['name' => 'password', 'label' => __('Password'), 'new' => false, 'need' => true])
<div class="md"><label for="{{ $name }}">{{ $label }}@if ($new) <small>{{ __('(8 characters or more)') }}</small>@endif</label>
    <div class="sandi"><input id="{{ $name }}" type="password" name="{{ $name }}" @required($need) @if ($new) minlength="8" autocomplete="new-password" @else autocomplete="current-password" @endif><button type="button" data-tunjuk="{{ $name }}" aria-pressed="false" aria-label="{{ __('Show password') }}"><x-ico n="mata" /></button></div>
</div>
