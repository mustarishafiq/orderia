@props(['name' => 'password', 'id' => null, 'label' => __('Password'), 'new' => false, 'need' => true])
@php($id ??= $name)
<div class="md"><label for="{{ $id }}">{{ $label }}@if ($new) <small>{{ __('(8 characters or more)') }}</small>@endif</label>
    <div class="sandi"><input id="{{ $id }}" type="password" name="{{ $name }}" @required($need) @if ($new) minlength="8" autocomplete="new-password" @else autocomplete="current-password" @endif><button type="button" data-tunjuk="{{ $id }}" aria-pressed="false" aria-label="{{ __('Show password') }}"><x-ico n="mata" /></button></div>
</div>
