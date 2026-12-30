<x-layout :title="__('COD money')" at="cod">
@if ($tab !== 'paid' && $couriers->isNotEmpty())
<nav class="hutang" aria-label="{{ __('Courier') }}">
    @foreach ($couriers as $x)<a href="{{ route('cod', ['tab' => $tab, 'courier' => $x->key]) }}" @if ($x->key === $c->key) aria-current="true" @endif><span class="nk"><x-tanda :c="(array) $x" s="32" /><strong>{{ __($x->name) }}</strong></span><b>{{ rm($x->rm) }}</b><span class="du"><span class="kelabu">{{ trans_choice(':n order|:n orders', (int) $x->n, ['n' => number_format($x->n)]) }}</span>@if ($x->late)<span class="st s-out">{{ __(':n late', ['n' => number_format($x->late)]) }}</span>@endif</span></a>@endforeach
</nav>
@endif
<section class="kd jadual-kd">
    <nav class="tabs" aria-label="{{ __('COD status') }}">@foreach (['due' => __('Not paid yet'), 'transit' => __('On the way'), 'paid' => __('Payments received')] as $k => $t)<a href="{{ route('cod', ['tab' => $k]) }}" @if ($tab === $k) aria-current="page" @endif>{{ $t }}<em>{{ number_format($n[$k]) }}</em></a>@endforeach</nav>
    @if ($tab === 'paid')
        @if ($payouts->isNotEmpty())<div class="tb th tb-p" aria-hidden="true"><span>{{ __('Courier') }}</span><span>{{ __('Orders') }}</span><span>{{ __('COD total') }}</span><span>{{ __('Courier fee') }}</span><span>{{ __('Received') }}</span><span></span></div>@endif
        @forelse ($payouts as $p)
        <div class="tb tb-p"><div class="nm"><x-tanda :c="$p->courierInfo()" s="38" /><div><strong>{{ __($p->courierInfo()['name']) }}</strong><span class="kelabu">{{ tarikh($p->received_on) }}@if ($p->ref), {{ $p->ref }}@endif</span></div></div><span class="bo">{{ number_format($p->orders) }}<small> {{ __('orders') }}</small></span><span class="jk">{{ rm($p->expected) }}</span><span class="cj">{{ rm($p->fee()) }}</span><strong class="tr">{{ rm($p->received) }}</strong><a class="bt" href="{{ route('cod.show', $p) }}"><x-ico n="mata" /><span>{{ __('View') }}</span></a></div>
        @empty<div class="kosong besar"><x-ico n="duit" s="40" /><strong>{{ __('No courier payments recorded yet.') }}</strong><p>{{ __('When a courier pays, tick its orders and record the payment.') }}</p></div>@endforelse
        {{ $payouts->links('pager') }}
    @elseif ($c)
    <form class="cari-baris" role="search"><input type="hidden" name="tab" value="{{ $tab }}"><input type="hidden" name="courier" value="{{ $c->key }}">
        <label class="cari"><x-ico n="cari" /><span class="sr">{{ __('Search orders') }}</span><input type="search" name="search" value="{{ $search }}" placeholder="{{ __('Order number, name, phone or tracking') }}"></label>
        <button type="button" class="bt" data-buka="p-tampal"><x-ico n="salin" /><span>{{ __('Paste courier list') }}</span></button></form>
    <form method="post" action="{{ route('cod.pick') }}" data-pukal data-jumlah="{{ $orders->total() }}">@csrf
        @foreach (['tab' => $tab, 'courier' => $c->key, 'search' => $search, 'all' => ''] as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
        @if ($orders->isNotEmpty())
        <div class="pukal"><label class="tanda-semua"><input type="checkbox" data-semua aria-label="{{ __('Tick every order on this page') }}"><span class="kelabu" data-tiada>{{ __('Tick the orders this payment covers') }}</span><strong data-ada hidden></strong></label>
            @if ($orders->total() > $orders->count())<button type="button" class="ln" data-ambil hidden>{{ __('Choose all :n', ['n' => number_format($orders->total())]) }}</button>@endif
            <div class="kanan"><strong class="jum" data-jum hidden></strong><button class="bt h" data-perlu disabled><x-ico n="duit" /><span>{{ __('Record payment') }}</span></button></div></div>
        <div class="tb th tb-c" aria-hidden="true"><span></span><span>{{ __('Order') }}</span><span>{{ __('Tracking') }}</span><span>{{ $tab === 'due' ? __('Delivered') : __('Handed over') }}</span><span>{{ __('COD') }}</span></div>
        @endif
        @forelse ($orders as $o)
        @php($t = $tab === 'due' ? $o->done_at : $o->shipped_at)
        <label class="tb tb-c"><input type="checkbox" name="ids[]" value="{{ $o->id }}" data-rm="{{ $o->total }}" aria-label="{{ __('Tick order #:n', ['n' => $o->number]) }}"><span class="od2"><a class="ln" href="{{ route('orders.show', $o) }}">#{{ $o->number }}</a><span>{{ $o->name }}</span></span><span class="tk2 kelabu">{{ $o->tracking ?: __('No tracking yet') }}</span><span class="hr">{{ $t ? tarikh($t) : '-' }}@if ($tab === 'due' && $t?->lt(\App\Support\CodDesk::limit())) <em class="st s-out">{{ __(':n days', ['n' => (int) $t->diffInDays(now())]) }}</em>@endif</span><strong class="tr">{{ rm($o->total) }}</strong></label>
        @empty<div class="kosong besar"><x-ico n="cari" s="40" /><strong>{{ __('No orders match.') }}</strong></div>@endforelse
        {{ $orders->links('pager') }}
    </form>
    @else
    <div class="kosong besar"><x-ico n="ok" s="40" /><strong>{{ $tab === 'due' ? __('Couriers owe you nothing right now.') : __('No COD parcels on the way.') }}</strong></div>
    @endif
</section>
@if ($tab !== 'paid' && $c)
<x-panel id="p-tampal" :title="__('Paste courier list')"><form method="post" action="{{ route('cod.pick') }}">@csrf<input type="hidden" name="courier" value="{{ $c->key }}">
    <p>{{ __('Copy the tracking or order number column from the :c statement and paste it here.', ['c' => __($c->name)]) }}</p>
    <label class="md">{{ __('Tracking or order numbers') }}<textarea name="list" rows="7" required maxlength="100000" autocapitalize="characters" spellcheck="false">{{ old('list') }}</textarea></label>
    <div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="silang" />{{ __('Close') }}</button><button class="bt h"><x-ico n="cari" />{{ __('Match orders') }}</button></div></form></x-panel>
@endif
</x-layout>
