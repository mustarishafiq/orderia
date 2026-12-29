@props(['label', 'hint', 'name' => 'code'])
{{-- Kotak imbas: pengimbas USB menaip dan tekan Enter, telefon guna kamera. --}}
<div class="imb" data-imbas data-wasm="{{ asset('js/zxing/zxing_reader.wasm') }}" data-lib="{{ asset('js/zxing/reader.js') }}">
    <div class="kam" data-kamera hidden><video playsinline muted></video><i></i><p data-kam-teks role="status">{{ __('Starting the camera') }}</p></div>
    <div class="imb-b"><label class="cari"><x-ico n="imbas" s="22" /><span class="sr">{{ $label }}</span><input name="{{ $name }}" maxlength="100" autocomplete="off" autocapitalize="characters" spellcheck="false" enterkeyhint="go" placeholder="{{ $hint }}" data-kod></label>
        <button type="button" class="bt l" data-kam-suis aria-pressed="false"><x-ico n="foto" /><span>{{ __('Camera') }}</span></button>{{ $slot }}</div>
</div>
