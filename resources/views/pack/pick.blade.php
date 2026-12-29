@php($need = $lines->sum('need')) @php($got = $lines->sum(fn ($x) => min($x->need, $x->got))) @php($dah = $lines->filter(fn ($x) => $x->got === $x->need)->count())
<x-layout :title="__('Pick list :c', ['c' => $l->code()])" at="pack" :back="route('pack')">
<section class="kd pl-a" data-ambil-k data-url="{{ route('picks.tick', $l) }}">
    <div class="pl-t"><div class="du"><strong><span data-dah>{{ $dah }}</span> / <span data-semua-n>{{ $lines->count() }}</span> {{ __('products picked') }}</strong><span class="kelabu"><span data-got>{{ number_format($got) }}</span> / <span data-need>{{ number_format($need) }}</span> {{ __('units') }}</span></div><div class="bar"><i class="b-ok" data-bar style="width: {{ $need ? $got / $need * 100 : 0 }}%"></i></div>
        <p class="kelabu">{{ trans_choice('For :n order|For :n orders', $orders->n, ['n' => number_format($orders->n)]) }}, {{ $gudang && $l->warehouse ? $l->warehouse->name.', ' : '' }}{{ $l->user?->name ?? '-' }}, {{ bila($l->created_at) }}</p></div>
    <div class="tindak rata"><form method="post" action="{{ route('picks.finish', $l) }}">@csrf<button class="bt h"><x-ico n="ok" />{{ __('Finish picking') }}</button></form><a class="bt" href="{{ route('picks.print', $l) }}" target="_blank"><x-ico n="cetak" /><span>{{ __('Print') }}</span></a><button type="button" class="bt x" data-buka="p-buang"><x-ico n="silang" /><span>{{ __('Remove list') }}</span></button></div>
</section>
@php($panjang = $lines->contains(fn ($x) => mb_strlen((string) $x->shelf) > 7))
<section class="kd jadual-kd">
    @forelse ($lines as $x)
    @php($p = $x->product)
    <form method="post" action="{{ route('picks.tick', $l) }}" @class(['am', 'am-p' => $panjang, 'dah' => $x->got === $x->need, 'kurang' => $x->got && $x->got < $x->need, 'lebih' => $x->got > $x->need]) data-am="{{ $p->id }}" data-need="{{ $x->need }}" data-got="{{ $x->got }}">@csrf<input type="hidden" name="product" value="{{ $p->id }}">
        <span @class(['rak', 'tiada' => ! $x->shelf])>{{ $x->shelf ?? '-' }}</span><x-pic :p="$p" s="56" />
        <div class="am-n"><strong>{{ $p->name }}</strong><span class="kelabu">{{ $p->variant ? $p->variant.', ' : '' }}{{ $p->sku }}</span><span class="kelabu am-o">{{ $x->need ? trans_choice('in :n order|in :n orders', $x->orders, ['n' => number_format($x->orders)]) : __('The order was cancelled') }}</span>
            <button type="button" class="ln am-s" data-buka="p-ada" data-ada-ini>{{ __('Not enough?') }}</button></div>
        <div class="am-q"><b>{{ number_format($x->need) }}</b><small data-am-teks>{{ $x->got > $x->need ? __('put back :n', ['n' => number_format($x->got - $x->need)]) : ($x->got && $x->got < $x->need ? __(':n short', ['n' => number_format($x->need - $x->got)]) : __('units')) }}</small></div>
        <button class="am-t" name="qty" value="{{ $x->got === $x->need && $x->need ? 0 : $x->need }}" aria-pressed="{{ $x->got === $x->need ? 'true' : 'false' }}" aria-label="{{ __('Picked :p', ['p' => trim($p->name.' '.$p->variant)]) }}"><x-ico n="ok" w="3" s="24" /></button>
    </form>
    @empty<div class="kosong besar"><x-ico n="senarai" s="40" /><strong>{{ __('Nothing left to pick.') }}</strong><p>{{ __('Every order in this list was cancelled.') }}</p></div>
    @endforelse
</section>
<x-panel id="p-ada" :title="__('How many did you find?')"><form method="post" action="{{ route('picks.tick', $l) }}" data-ada-f>@csrf<input type="hidden" name="product">
    <p><strong data-ada-nama></strong><br><span class="kelabu">{{ __('Needed') }}: <span data-ada-need></span></span></p>
    <label class="md jarak-a">{{ __('Units found') }}<input name="qty" type="number" min="0" inputmode="numeric" required></label>
    <div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="silang" />{{ __('Close') }}</button><button class="bt h"><x-ico n="ok" />{{ __('Save') }}</button></div></form></x-panel>
<x-panel id="p-buang" :title="__('Remove this list?')"><form method="post" action="{{ route('picks.destroy', $l) }}">@csrf @method('delete')
    <p>{{ __('The ticks are lost. Orders that are not packed yet can go into another list.') }}</p>
    <div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="kiri" />{{ __('Keep it') }}</button><button class="bt m"><x-ico n="silang" />{{ __('Remove list') }}</button></div></form></x-panel>
</x-layout>
