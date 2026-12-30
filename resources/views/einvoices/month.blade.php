@php($bila = $b->m->isCurrentMonth())
<x-layout :title="__('e-Invoice for :m', ['m' => $b->name])" at="einvoices" :back="route('einvoices')">
<section class="kd ei-a">
    <div class="ei-p"><x-ei-ikon k="group" /><div><h2>{{ $b->name }}</h2><span class="kelabu">{{ $bila ? __('Sales are still coming in. This closes on :d.', ['d' => tarikh($b->m->copy()->endOfMonth())]) : __('LHDN wants it by :d.', ['d' => tarikh($b->due)]) }}</span></div><span class="st {{ $b->state[1] }}">{{ $b->state[0] }}</span></div>
    <dl class="ei-s">
        <div class="ka"><dt>{{ $bila ? __('So far') : ($b->left['n'] ? __('To be sent') : __('Sent')) }}</dt><dd>{{ rm($b->left['n'] ? $b->left['rm'] : $b->done['rm']) }}</dd><small>{{ trans_choice(':n order|:n orders', $x = $b->left['n'] ?: $b->done['n'], ['n' => number_format($x)]) }}</small></div>
        <div><dt>{{ __('Buyer e-Invoices') }}</dt><dd>{{ rm($own['rm']) }}</dd><small>{{ trans_choice(':n order|:n orders', $own['n'], ['n' => number_format($own['n'])]) }}</small></div>
        <div><dt>{{ __('Marketplaces') }}</dt><dd>{{ rm($mp['rm']) }}</dd><small>{{ __('Not included, they issue their own') }}</small></div>
    </dl>
    @if ($b->left['n'] && ! $bila)
        @if ($l->ready())<form method="post">@csrf<button class="bt h"><x-ico n="hantar" />{{ __('Send to LHDN') }}</button><span class="kelabu">{{ $l->auto && now()->day < 3 && ! $b->due->isPast() ? __('Or leave it. Orderia sends it by itself on the 3rd.') : __('Buyers can no longer ask for their own e-Invoice after this.') }}</span></form>
        @else<p class="nota-kos"><x-ico n="amaran" s="18" /><span>{{ __('Complete the tax details of the shop in Settings first.') }}</span></p>@endif
    @endif
</section>
@if ($b->asked['n'])<section class="kd perlu ei-mt"><i><x-ico n="orang" s="22" /></i><div><strong>{{ trans_choice(':n buyer is waiting for an e-Invoice|:n buyers are waiting for an e-Invoice', $b->asked['n'], ['n' => number_format($b->asked['n'])]) }}</strong><p>{{ __('Their orders, :rm, are kept out of the monthly e-Invoice until you answer.', ['rm' => rm($b->asked['rm'])]) }}</p></div><a class="bt h" href="{{ route('einvoices') }}"><x-ico n="mata" />{{ __('Check requests') }}</a></section>@endif
@if ($big->isNotEmpty())
<section class="kd jadual-kd"><div class="kh"><div><h2>{{ __('Sales over RM10,000') }}</h2><p class="kelabu">{{ __('LHDN does not allow these in the monthly e-Invoice. Ask the buyer for their details.') }}</p></div></div>
    @foreach ($big as $o)<div class="ei"><x-ei-ikon k="invoice" /><span class="ei-n"><strong>{{ $o->name }}</strong><small>{{ __('Order #:n', ['n' => $o->number]) }}</small></span><span class="ei-r"><b>{{ rm((int) $o->net) }}</b></span><a class="bt l" href="{{ route('einvoices.create', $o) }}"><x-ico n="invois" />{{ __('Create') }}</a></div>@endforeach</section>
@endif
<section class="kd jadual-kd"><div class="kh"><h2>{{ __('Sent for this month') }}</h2></div>
    @forelse ($b->docs as $i)<a class="ei" href="{{ route('einvoices.show', $i) }}"><x-ei-ikon k="group" /><span class="ei-n"><strong>{{ $i->number }}</strong><small>{{ trans_choice(':n order|:n orders', $i->orders, ['n' => number_format($i->orders)]) }}</small></span><span class="ei-r"><b>{{ rm($i->total) }}</b><small>{{ bila($i->created_at) }}</small></span><span class="st {{ $i->tone() }}">{{ $i->statusName() }}</span></a>
    @empty<div class="kosong"><x-ico n="kalendar" s="36" /><strong>{{ $bila ? __('The month is not over yet.') : __('Nothing sent yet.') }}</strong></div>@endforelse
</section>
</x-layout>
