<x-layout :title="$p ? $p->name : __('Stock history')" at="stock" :back="route('stock')">
<section class="kd jadual-kd">
    @if ($p)<div class="cari-baris"><span class="kelabu">{{ __('Showing :p only', ['p' => trim($p->name.' '.$p->variant)]) }}</span><a class="bt" href="{{ route('stock.history') }}"><x-ico n="semula" />{{ __('Show all products') }}</a></div>@endif
    @if ($moves->isNotEmpty())<div class="tb th tj" aria-hidden="true"><span>{{ __('Product') }}</span><span>{{ __('What happened') }}</span><span>{{ __('Change') }}</span><span>{{ __('Balance') }}</span><span>{{ __('By') }}</span></div>@endif
    @forelse ($moves as $m)
    <div class="tb tj"><div class="nm"><x-pic :p="$m->product" s="44" /><div><a class="ln" href="{{ route('stock.history', ['product' => $m->product_id]) }}">{{ $m->product->name }}</a><span class="kelabu">{{ $m->product->sku }}</span></div></div><span class="ap">{{ $m->kindName() }}@if ($m->order) <a class="ln" href="{{ route('orders.show', $m->order) }}">#{{ $m->order->number }}</a>@endif @if ($m->purchase)@can('stock')<a class="ln" href="{{ route('purchases.show', $m->purchase) }}">{{ $m->purchase->code() }}</a>@else{{ $m->purchase->code() }}@endcan @endif @if ($m->note)<small class="kelabu">{{ $m->note }}</small>@endif</span><strong @class(['tk', 'naik' => $m->qty > 0, 'turun' => $m->qty < 0])>{{ $m->qty > 0 ? '+' : '' }}{{ number_format($m->qty) }}</strong><span class="bk"><small>{{ __('Balance') }}</small>{{ number_format($m->balance) }}</span><span class="ol">{{ $m->user?->name }}<small class="kelabu">{{ bila($m->created_at) }}</small></span></div>
    @empty<div class="kosong besar"><x-ico n="jam" s="40" /><strong>{{ __('No stock changes yet.') }}</strong></div>@endforelse
    {{ $moves->links('pager') }}
</section>
</x-layout>
