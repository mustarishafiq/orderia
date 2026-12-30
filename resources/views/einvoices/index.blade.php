@php($aktif = count(array_filter([$f['kind'], $f['status']])))
<x-layout :title="__('e-Invoice')" at="einvoices">
@if ($l->broken_at)<section class="kd perlu"><i><x-ico n="amaran" s="22" /></i><div><strong>{{ __('LHDN no longer accepts the connection') }}</strong><p>{{ __('Waiting e-Invoices go out once it is connected again.') }}</p></div>@can('admin')<a class="bt h" href="{{ route('einvoice.link') }}"><x-ico n="sambung" />{{ __('Connect again') }}</a>@endcan</section>@endif
@if ($l->mode !== 'production')<p class="nota-kos ei-d"><x-ico n="amaran" s="18" /><span>{{ $l->mode === 'demo' ? __('Trial mode. Nothing is sent to LHDN.') : __('Connected to the LHDN test system. These are not real e-Invoices.') }}</span></p>@endif
@if ($askn)
<section class="kd jadual-kd ei-mh"><div class="kh"><div><h2>{{ __('Buyer requests') }} <em class="kira">{{ number_format($askn) }}</em></h2><p class="kelabu">{{ __('Buyers filled these in themselves.') }}</p></div>
    @if ($todo['asked'])<form method="post" action="{{ route('einvoices.approve') }}">@csrf<button class="bt h"><x-ico n="hantar" />{{ __('Approve all :n', ['n' => number_format($todo['asked'])]) }}</button></form>@endif</div>
    @foreach ($asks as $q)<a class="ei" href="{{ route('einvoices.create', $q->order) }}"><x-ei-ikon k="invoice" /><span class="ei-n"><strong>{{ $q->data['name'] }}</strong><small>{{ __('Order #:n', ['n' => $q->order->number]) }}, {{ $q->typeName() }}</small></span><span class="st {{ $q->status === 'ready' ? '' : (\App\Support\InvoiceAsk::sold($q->order) ? 'o-new' : 's-low') }}">{{ $q->status === 'ready' ? __('Approved') : (\App\Support\InvoiceAsk::sold($q->order) ? __('To check') : __('Not paid yet')) }}</span><span class="ei-r"><b>{{ rm($q->order->total) }}</b><small>{{ bila($q->asked_at) }}</small></span></a>@endforeach
    @if ($askn > $asks->count())<p class="kelabu ei-lagi">{{ __('And :n more. They appear here as these are answered.', ['n' => number_format($askn - $asks->count())]) }}</p>@endif
</section>
@endif
<div class="g2 ei-g">
<section class="kd jadual-kd">
    <div class="kh"><h2>{{ __('All e-Invoices') }}</h2>@can('admin')<a class="ln" href="{{ route('einvoice.link') }}">{{ __('Settings') }}<x-ico n="kanan" s="16" /></a>@endcan</div>
    @if ($list->isNotEmpty() || $aktif || $f['search'] !== '')
    <form class="cari-baris tapis" role="search">
        <label class="cari"><x-ico n="cari" /><span class="sr">{{ __('Search e-Invoices') }}</span><input type="search" name="search" value="{{ $f['search'] }}" placeholder="{{ __('e-Invoice number, order number or name') }}"></label>
        <button type="button" class="bt btn-tapis" data-buka-tapis aria-expanded="false" aria-controls="tapisan"><x-ico n="tapis" /><span>{{ __('Filter') }}</span>@if ($aktif)<em>{{ $aktif }}</em>@endif</button>
        <div class="tapisan" id="tapisan"><select name="kind" data-hantar aria-label="{{ __('Kind') }}" @class(['pilih' => $f['kind']])><option value="">{{ __('All kinds') }}</option>@foreach (\App\Models\Invoice::kindNames() as $k => $n)<option value="{{ $k }}" @selected($f['kind'] === $k)>{{ $n }}</option>@endforeach</select>
        <select name="status" data-hantar aria-label="{{ __('Status') }}" @class(['pilih' => $f['status']])><option value="">{{ __('All statuses') }}</option>@foreach (\App\Models\Invoice::statusNames() as $k => $n)<option value="{{ $k }}" @selected($f['status'] === $k)>{{ $n }}</option>@endforeach</select></div></form>
    @endif
    @forelse ($list as $i)
    <a class="ei" href="{{ route('einvoices.show', $i) }}"><x-ei-ikon :k="$i->kind" /><span class="ei-n"><strong>{{ $i->kind === 'group' ? $i->monthName() : ($i->buyer('type') === 'public' ? __('Order #:n', ['n' => $i->order?->number]) : $i->buyer('name')) }}</strong><small>{{ $i->kindName() }} {{ $i->number }}</small></span><span class="st {{ $i->tone() }}">{{ $i->statusName() }}</span><span class="ei-r"><b>{{ rm($i->isNote() ? -$i->total : $i->total) }}</b><small>{{ bila($i->created_at) }}</small></span></a>
    @empty<div class="kosong besar"><x-ico :n="$aktif || $f['search'] !== '' ? 'cari' : 'invois'" s="40" /><strong>{{ $aktif || $f['search'] !== '' ? __('No e-Invoices match.') : __('No e-Invoices yet.') }}</strong>@unless ($aktif || $f['search'] !== '')<p>{{ __('Open an order to make one for its buyer, or wait for the month to end.') }}</p>@endunless</div>@endforelse
    {{ $list->links('pager') }}
</section>
<div class="gl ei-t">
    <section class="kd"><h2>{{ __('Monthly e-Invoice') }}</h2>
        <div class="ei-b">@foreach ($months as $b)<a href="{{ route('einvoices.month', $b->key) }}"><span><strong>{{ $b->name }}</strong><small>{{ trans_choice(':n order|:n orders', $b->done['n'] ?: $b->left['n'], ['n' => number_format($b->done['n'] ?: $b->left['n'])]) }}, {{ rm($b->done['rm'] ?: $b->left['rm']) }}</small></span><span class="st {{ $b->state[1] }}">{{ $b->state[0] }}</span><x-ico n="kanan" s="16" /></a>@endforeach</div>
        <p class="kelabu ei-k">{{ $l->auto ? __('Orderia sends it by itself on the 3rd.') : __('Open the month and send it yourself.') }}</p>
    </section>
    @if ($todo['big'] || $todo['invalid'])
    <section class="kd"><h2>{{ __('Needs your attention') }}</h2><div class="ei-b">
        @if ($todo['big'])<a href="{{ route('einvoices.month', $months[1]->key ?? $months[0]->key) }}"><span><strong>{{ trans_choice(':n sale over RM10,000|:n sales over RM10,000', $todo['big'], ['n' => $todo['big']]) }}</strong><small>{{ __('Each needs its own e-Invoice') }}</small></span><x-ico n="kanan" s="16" /></a>@endif
        @if ($todo['invalid'])<a href="{{ route('einvoices', ['kind' => 'invoice', 'status' => 'invalid']) }}"><span><strong>{{ trans_choice(':n rejected by LHDN|:n rejected by LHDN', $todo['invalid'], ['n' => $todo['invalid']]) }}</strong><small>{{ __('Fix the details and make it again') }}</small></span><x-ico n="kanan" s="16" /></a>@endif</div></section>
    @endif
    @if ($loose->isNotEmpty())
    <section class="kd"><h2>{{ __('Refunds after the e-Invoice') }}</h2><p class="kelabu">{{ __('LHDN needs a note for each, or the e-Invoice cancelled.') }}</p>
        <div class="ei-b">@foreach ($loose->take(5) as $x)<a href="{{ route('orders.show', $x->order) }}"><span><strong>{{ __('Order #:n', ['n' => $x->order->number]) }}</strong><small>{{ $x->order->name }}</small></span><b>{{ rm($x->rm) }}</b><x-ico n="kanan" s="16" /></a>@endforeach</div>
        <form method="post" action="{{ route('einvoices.settle') }}">@csrf<button class="bt h penuh"><x-ico n="ok" />{{ trans_choice('Put :n right|Put all :n right', $loose->count(), ['n' => $loose->count()]) }}</button></form></section>
    @endif
</div>
</div>
</x-layout>
