<x-layout :title="__('My account')" at="account">
<div class="g2 sama"><form method="post" enctype="multipart/form-data" class="kd">@csrf @method('put')<h2>{{ __('Profile') }}</h2>
    <div class="medan2"><label class="foto pj"><x-muka :u="$me" s="72" data-lihat /><span><strong>{{ __('Change photo') }}</strong><small>{{ __('JPG, PNG or WebP') }}</small></span><input type="file" name="photo" accept="image/jpeg,image/png,image/webp" data-foto class="sr"></label>
    <label class="md">{{ __('Name') }}<input name="name" required maxlength="80" value="{{ old('name', $me->name) }}" @readonly($me->isAgent())></label><label class="md">{{ __('E-mail') }}<input value="{{ $me->email }}" disabled></label>
    <x-password name="current" :label="__('Current password')" :need="false" /><x-password new :label="__('New password')" :need="false" /></div>
    <button class="bt h"><x-ico n="ok" />{{ __('Save') }}</button></form>
<div class="gl"><section class="kd"><h2>{{ __('Language') }}</h2><x-lang /></section><section class="kd"><h2>{{ __('Log out') }}</h2><p class="kelabu">{{ __('Log out if other people use this computer or phone.') }}</p><form method="post" action="{{ route('logout') }}">@csrf<button class="bt x"><x-ico n="keluar" />{{ __('Log out') }}</button></form></section></div></div>
</x-layout>
