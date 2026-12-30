{{-- Bil online satu order, untuk staf dan ejen: apa yang berlaku, dan pautan untuk pembeli. --}}
@props(['o', 'l' => null, 'ejen' => false])
@php
    use App\Support\PayDesk;
    $url = $l && PayDesk::payable($o) ? PayDesk::url($o) : null;
    $nampak = $ejen ? collect() : $o->payments->where('status', 'paid');
    $buka = $o->payments->whereIn('status', ['open', 'closing'])->whereNotNull('ref')->first();
    $had = PayDesk::deadline($o, \App\Models\GatewayLink::mine());
    $wa = $url && $o->canCall() ? 'https://wa.me/'.$o->phone.'?text='.rawurlencode(__('Hi :n, here is the payment link for order #:o, :rm:', ['n' => $o->name, 'o' => $o->number, 'rm' => rm($o->total)])."\n$url") : null;
@endphp
@foreach ($nampak as $p)
<div @class(['by-p', 'teruk' => $p->isStuck()])><i><x-ico :n="$p->isStuck() ? 'amaran' : \App\Models\Payment::METHOD_ICONS[$p->method ?? 'other']" /></i><div><strong>{{ $p->isStuck() ? $p->trouble()[0] : $p->methodName() }}</strong><span>{{ rm($p->amount) }}, {{ bila($p->paid_at) }}</span><span class="by-ref">{{ $p->link->name() }} {{ $p->ref }}</span>
    @if ($p->test)<span class="st s-low">{{ __('Test, no money came in') }}</span>@endif
    @if ($p->solved_at)<span class="st s-off">{{ __('Settled with the buyer') }}</span>@endif
    @if ($p->isStuck())<p>{{ $p->trouble()[1] }}</p>@can('sales')<button type="button" class="bt" data-buka="p-selesai{{ $p->id }}"><x-ico n="ok" />{{ __('Mark as settled') }}</button>@endcan @endif</div></div>
@endforeach
@if ($url)
<div class="by-l"><strong>{{ __('Payment link') }}</strong>
    <div class="salin-m"><input readonly value="{{ $url }}" aria-label="{{ __('Payment link') }}"><button type="button" data-salin="{{ $url }}" title="{{ __('Copy') }}"><x-ico n="salin" /><span class="sr">{{ __('Copy') }}</span></button></div>
    <div @class(['by-2' => $wa && $buka && ! $ejen])>@if ($wa)<a class="bt l" href="{{ $wa }}" target="_blank" rel="noopener"><x-ico n="wa" />WhatsApp</a>@endif @if ($buka && ! $ejen && Gate::check('sales'))<form method="post" action="{{ route('payments.ask', $o) }}">@csrf<button class="bt"><x-ico n="semula" />{{ __('Check now') }}</button></form>@endif</div>
    @if ($l->demo || $l->test)<p class="kelabu">{{ $l->demo ? __('Trial mode, so buyers pay at a sample bank.') : __('Test mode, so buyers cannot pay with this link yet.') }}</p>@elseif ($had)<p class="kelabu">{{ __('Cancelled by itself if not paid by :d.', ['d' => bila($had)]) }}</p>@endif
</div>
@elseif ($buka && ! $ejen && Gate::check('sales') && ! $o->paid_at)<form method="post" action="{{ route('payments.ask', $o) }}">@csrf<button class="bt"><x-ico n="semula" />{{ __('Check now') }}</button></form>
@endif
