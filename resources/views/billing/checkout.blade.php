@php
    use App\Support\Sub;
    $jumlah = $p->price($m);
    $wa = $o->phone ? "https://wa.me/$o->phone?text=".rawurlencode(__('Hi, I paid :rm for the :p plan (:m) for :s. Here is the receipt.', ['rm' => rm($jumlah), 'p' => $p->name, 'm' => \App\Models\SubBill::span($m), 's' => $t->name])) : null;
@endphp
<x-layout :title="__('Pay for your plan')" at="billing" :back="route('billing')">
<div class="g2 la-c">
<section class="kd"><h2>{{ __('What you get') }}</h2>
    <div class="la-a kecil"><i><x-ico n="mahkota" s="24" /></i><div><h3>{{ $p->name }}</h3><p>{{ implode(', ', $p->lines()) }}</p></div></div>
    <dl class="la-d"><dt>{{ __('Length') }}</dt><dd>{{ \App\Models\SubBill::span($m) }}</dd><dt>{{ __('Starts') }}</dt><dd>{{ $x['from']->isToday() ? __('Today') : tarikh($x['from']) }}</dd>@if ($x['extra'])<dt>{{ __('Extra days') }}</dt><dd>{{ trans_choice(':n day|:n days', $x['extra'], ['n' => $x['extra']]) }}</dd>@endif<dt>{{ __('Last day') }}</dt><dd><strong>{{ tarikh(Sub::last($x['until'])) }}</strong></dd></dl>
    @if ($x['now'])<p class="nota-kos la-i"><x-ico n="kalendar" s="18" /><span>{{ __('The new plan starts at once. What is left of :p is turned into the extra days above.', ['p' => $s->plan->name]) }}</span></p>
    @elseif ($s->state === 'active' && $s->plan->id !== $p->id)<p class="nota-kos la-i"><x-ico n="kalendar" s="18" /><span>{{ __('You keep :p until its last day. The smaller plan starts after that.', ['p' => $s->plan->name]) }}</span></p>
    @elseif ($s->state === 'trial' && $x['extra'])<p class="nota-kos la-i"><x-ico n="kalendar" s="18" /><span>{{ __('The days left in your free trial are added, so nothing is lost by paying early.') }}</span></p>@endif
</section>
<section class="kd by-k">
    <p class="by-rm"><small>{{ __('Amount to pay') }}</small><strong>{{ rm($jumlah) }}</strong></p>
    @if ($l)
    <form method="post">@csrf<input type="hidden" name="plan" value="{{ $p->id }}"><input type="hidden" name="months" value="{{ $m }}"><button class="bt h besar"><x-ico n="kad" />{{ __('Pay now') }}</button></form>
    <ul class="by-c"><li><x-ico n="bank" s="18" />{{ __('Online banking') }}</li><li><x-ico n="kad" s="18" />{{ __('Card') }}</li><li><x-ico n="qr" s="18" />{{ __('E-wallet') }}</li></ul>
    <p class="kelabu by-n">{{ $l->demo ? __('Trial mode. The next page is a sample bank and no money moves.') : ($l->test ? __('Test mode. Only the owner of :app can pay with it.', ['app' => config('app.name')]) : __('You pay on the secure page of :g, then come back here.', ['g' => $l->name()])) }}</p>
    @endif
    @if ($o->banks())
    <div @class(['la-bank', 'atau' => $l])><strong>{{ $l ? __('Or transfer to our bank') : __('Transfer to our bank') }}</strong>
        <dl class="la-d"><dt>{{ __('Bank') }}</dt><dd>{{ $o->bank_name }}</dd><dt>{{ __('Name') }}</dt><dd>{{ $o->bank_holder }}</dd></dl>
        <div class="salin-m"><input readonly value="{{ $o->bank_account }}" aria-label="{{ __('Account number') }}"><button type="button" data-salin="{{ preg_replace('/\D/', '', $o->bank_account) }}" title="{{ __('Copy') }}"><x-ico n="salin" /><span class="sr">{{ __('Copy') }}</span></button></div>
        @if ($wa)<a class="bt {{ $l ? '' : 'h' }}" href="{{ $wa }}" target="_blank" rel="noopener"><x-ico n="wa" />{{ __('Send the receipt') }}</a>@endif
        <p class="kelabu">{{ __('The plan starts once we have checked the transfer.') }}</p></div>
    @elseif (! $l)<p class="nota-kos"><x-ico n="amaran" s="18" /><span>{{ __('Online payment is not available right now. Try again in a while.') }}</span></p>@endif
</section>
</div>
</x-layout>
