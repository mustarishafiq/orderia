{{-- Kad bayaran online untuk pembeli. Dipakai di halaman bayaran dan halaman order kedai online. --}}
@props(['o', 'utama' => false])
@php
    use App\Support\PayDesk;
    $l = PayDesk::offered();
    $tunggu = (int) session('menunggu');
    $had = PayDesk::deadline($o, \App\Models\GatewayLink::mine());
    $email = $l && \App\Support\Pay\Gateway::for($l)->needsEmail($o);
@endphp
<section class="kd by-k" id="pay">
    @if ($utama)<h1>{{ __('Pay for order #:n', ['n' => $o->number]) }}</h1>@else<h2>{{ __('Pay online') }}</h2>@endif
    <p class="by-rm"><small>{{ __('Amount to pay') }}</small><strong>{{ rm($o->total) }}</strong></p>
    @if (! $l)
    <p class="nota-kos"><x-ico n="amaran" s="18" /><span>{{ __('Online payment is not available right now. Try again in a while, or contact the shop.') }}</span></p>
    @elseif ($tunggu && $tunggu < 8)
    <div class="by-t" role="status"><i aria-hidden="true"></i><div><strong>{{ __('Checking your payment') }}</strong><span>{{ __('Banks can take a minute. This page updates by itself.') }}</span></div></div>
    @else
    @if ($tunggu)<p class="nota-kos"><x-ico n="jam" s="18" /><span>{{ __('We have not heard from your bank yet. If money left your account, wait a while before you pay again.') }}</span></p>@endif
    <form method="post" action="{{ \App\Support\PayDesk::url($o) }}">@csrf
        @if ($email)<label class="md">{{ __('Email') }}<input name="email" type="email" required maxlength="190" autocomplete="email" value="{{ old('email') }}"><small class="kelabu">{{ __('The payment receipt is sent here.') }}</small></label>@endif
        <button class="bt h besar"><x-ico n="kad" />{{ __('Pay now') }}</button></form>
    <ul class="by-c"><li><x-ico n="bank" s="18" />{{ __('Online banking') }}</li><li><x-ico n="kad" s="18" />{{ __('Card') }}</li><li><x-ico n="qr" s="18" />{{ __('E-wallet') }}</li></ul>
    <p class="kelabu by-n">{{ $l->demo ? __('Trial mode. The next page is a sample bank and no money moves.') : ($l->test ? __('Test mode. Only you and your staff can see this button.') : __('You pay on the secure page of :g, then come back here.', ['g' => $l->name()])) }}</p>
    @endif
    @if ($had && ! $tunggu)<p class="nota-kos"><x-ico n="jam" s="18" /><span>{{ __('Pay before :d, or the order is cancelled by itself.', ['d' => bila($had)]) }}</span></p>@endif
</section>
