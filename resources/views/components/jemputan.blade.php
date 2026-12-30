{{-- Pautan jemputan sekali guna, untuk ejen dan staf. --}}
@props(['i', 'phone' => null, 'text' => ''])
<div class="jemput"><div><strong>{{ __('Send this link to :n', ['n' => $i['name']]) }}</strong><p class="kelabu">{{ __('It works once and expires in 7 days.') }}</p></div>
    <div class="salin-m"><input readonly value="{{ $i['url'] }}" aria-label="{{ __('Invite link') }}"><button type="button" data-salin="{{ $i['url'] }}" title="{{ __('Copy') }}"><x-ico n="salin" /><span class="sr">{{ __('Copy') }}</span></button></div>
    @if ($phone)<a class="bt h" href="https://wa.me/{{ $phone }}?text={{ rawurlencode($text) }}" target="_blank" rel="noopener"><x-ico n="wa" />{{ __('Send by WhatsApp') }}</a>@endif</div>
