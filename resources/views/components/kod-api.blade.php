{{-- Contoh kod dengan butang salin. --}}
@props(['label', 'text'])
<figure class="dv-x"><figcaption>{{ $label }}<button type="button" data-salin="{{ $text }}"><x-ico n="salin" s="16" /><span>{{ __('Copy') }}</span></button></figcaption><pre tabindex="0"><code>{{ $text }}</code></pre></figure>
