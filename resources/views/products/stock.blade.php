@php($semua = $gudang->isNotEmpty() && ! $here)
<x-layout :title="__('Stock')" at="stock">
<section class="kd jadual-kd">
    <div class="tabs">@foreach (array_diff_key($tabs, ['off' => 1]) as $k => [$n, $b])<a href="{{ route('stock', array_filter(['tab' => $k === 'all' ? null : $k, 'search' => $search])) }}" @if ($tab === $k) aria-current="page" @endif>{{ $n }}<em>{{ number_format($b) }}</em></a>@endforeach</div>
    <form @class(['cari-baris', 'cb-g' => $gudang->isNotEmpty()]) role="search">@if ($tab !== 'all')<input type="hidden" name="tab" value="{{ $tab }}">@endif
        <label class="cari"><x-ico n="cari" /><span class="sr">{{ __('Search products') }}</span><input type="search" name="search" value="{{ $search }}" placeholder="{{ __('Product name, SKU or shelf') }}"></label>
        <x-gudang :all="$gudang" :now="$here?->id" :any="__('All warehouses')" data-hantar />
        <a class="bt" href="{{ route('stock.history') }}"><x-ico n="jam" /><span>{{ __('Stock history') }}</span></a>@if ($gudang->isNotEmpty())@can('stock')<a class="bt l" href="{{ route('transfers.create', $here ? ['from' => $here->id] : []) }}"><x-ico n="pindah" /><span>{{ __('Move stock') }}</span></a>@endcan @else @can('admin')<a class="bt l" href="{{ route('purchases') }}"><x-ico n="troli" /><span>{{ __('What to buy') }}</span></a>@endcan @endif</form>
    @if ($products->isNotEmpty())
    <div class="tb ts th" aria-hidden="true"><span>{{ __('Product') }}</span><span>{{ __('On the shelf') }}</span><span>{{ __('Reserved') }}</span><span>{{ __('Can be sold') }}</span><span>{{ __('Minimum') }}</span><span>{{ __('Status') }}</span><span></span></div>
    @endif
    @forelse ($products as $p)
    @php($rak = $here ? $p->shelf : ($semua ? null : $p->stocks->firstWhere('shelf', '!=', null)?->shelf))
    <div class="tb ts"><div class="nm"><x-pic :p="$p" /><div><a class="tj" href="{{ route('stock.show', $p) }}"><strong>{{ $p->name }}</strong></a><span class="kelabu">{{ $p->variant ? $p->variant.', ' : '' }}{{ $p->sku }}{{ $rak ? ', '.__('shelf :s', ['s' => $rak]) : '' }}</span></div></div><span class="oh2"><small>{{ __('On the shelf') }}</small>{{ number_format($p->on_hand) }}</span><span class="rs"><small>{{ __('Reserved') }}</small>{{ number_format($p->reserved) }}</span><strong class="bj"><small>{{ __('Can be sold') }} </small>{{ number_format($p->free()) }}<span> {{ __('units') }}</span></strong><span class="mn">{{ number_format($p->low_at) }}</span><span class="lv"><span class="st s-{{ $p->level() }}">{{ $p->levelName() }}</span></span>
        <span class="ak">@if ($semua)<a class="bt" href="{{ route('stock.show', $p) }}" aria-label="{{ __('Stock of :p in each warehouse', ['p' => trim($p->name.' '.$p->variant)]) }}"><x-ico n="kanan" /></a>@else @can('stock')<x-laras-btn :p="$p" :ada="$p->on_hand" :w="$here" />@endcan @endif</span></div>
    @empty
    <div class="kosong besar"><x-ico n="stok" s="40" /><strong>{{ $tab === 'low' || $tab === 'out' ? __('All good, nothing to top up.') : __('No products match.') }}</strong></div>
    @endforelse
    {{ $products->links('pager') }}
</section>
<x-laras />
</x-layout>
