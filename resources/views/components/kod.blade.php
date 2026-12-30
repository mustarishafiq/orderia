@props(['url'])
{{-- Medan kod diskaun dalam ringkasan order. Kiraannya dalam app.js, semakan sebenar masa simpan. --}}
<div class="kp" data-kupon="{{ $url }}">
    <div class="du kp-i"><label for="kupon">{{ __('Discount code') }}</label><span class="kp-m"><input id="kupon" name="coupon" maxlength="24" autocapitalize="characters" autocomplete="off" spellcheck="false" value="{{ old('coupon') }}"><button type="button" class="bt l" data-guna-kod><x-ico n="ok" />{{ __('Use') }}</button></span></div>
    <div class="du kp-a" hidden><span class="kp-n"><x-ico n="tag" s="17" /><b data-kp-kod></b><small data-kp-teks></small></span><span data-kp-rm></span><button type="button" class="kp-x" data-buang-kod aria-label="{{ __('Remove the code') }}" title="{{ __('Remove the code') }}"><x-ico n="silang" s="17" /></button></div>
    <p class="kp-s" role="status" hidden></p>
</div>
