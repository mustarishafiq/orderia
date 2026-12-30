<x-layout :title="__('Products')" at="products">
<section class="kd jadual-kd">
    <div class="tabs">@foreach ($tabs as $k => [$n, $b])<a href="{{ route('products', array_filter(['tab' => $k === 'all' ? null : $k, 'search' => $search])) }}" @if ($tab === $k) aria-current="page" @endif>{{ $n }}<em>{{ number_format($b) }}</em></a>@endforeach</div>
    <form class="cari-baris" role="search">@if ($tab !== 'all')<input type="hidden" name="tab" value="{{ $tab }}">@endif
        <label class="cari"><x-ico n="cari" /><span class="sr">{{ __('Search products') }}</span><input type="search" name="search" value="{{ $search }}" placeholder="{{ __('Product name, SKU or shelf') }}"></label>
        @can('admin')<button type="button" class="bt h rk" data-buka="p-pilih"><x-ico n="tambah" /><span>{{ __('Add') }}</span></button>@endcan</form>
    @if ($products->isNotEmpty())
    <div class="tb tp th" aria-hidden="true"><span>{{ __('Product') }}</span><span>{{ __('Price') }}</span><span>{{ __('Cost') }}</span><span>{{ __('Can be sold') }}</span><span>{{ __('Status') }}</span><span></span></div>
    @endif
    @forelse ($products as $p)
    <div class="tb tp"><div class="nm"><x-pic :p="$p" /><div><strong>{{ $p->name }}</strong>@if ($p->bundle)<span class="st b-set"><x-ico n="set" s="15" />{{ __('Bundle of :n', ['n' => $p->parts->sum('pivot.qty')]) }}</span>@endif<span class="kelabu">{{ $p->variant ? $p->variant.', ' : '' }}{{ $p->sku }}@if (! $p->bundle && $pilihan->isEmpty() && $rak = $p->stocks->firstWhere('shelf', '!=', null)?->shelf), {{ __('shelf :s', ['s' => $rak]) }}@endif</span></div></div><strong class="hg">{{ rm($p->price) }}</strong><span class="kos-p">@can('admin'){{ rm($p->unitCost()) }}@else-@endcan</span><strong class="bj"><small>{{ __('Can be sold') }} </small>{{ number_format($p->free()) }}<span> {{ __('units') }}</span></strong><span class="lv"><span class="st s-{{ $p->active ? $p->level() : 'off' }}">{{ $p->active ? $p->levelName() : __('Not sold') }}</span></span><span class="ak">@can('admin')@if ($p->bundle)<a class="bt" href="{{ route('bundles.edit', $p) }}"><x-ico n="ubah" /><span>{{ __('Edit') }}</span></a>@else<button type="button" class="bt" data-buka="p-{{ $p->id }}"><x-ico n="ubah" /><span>{{ __('Edit') }}</span></button>@endif @endcan</span></div>
    @empty
    <div class="kosong besar"><x-ico n="kotak" s="40" /><strong>{{ $search || $tab !== 'all' ? __('No products match.') : __('No products yet.') }}</strong>@if (! $search && $tab === 'all')@can('admin')<button type="button" class="bt h" data-buka="p-pilih"><x-ico n="tambah" />{{ __('Add your first product') }}</button>@endcan @endif</div>
    @endforelse
    {{ $products->links('pager') }}
</section>
@can('admin')
<x-panel id="p-pilih" :title="__('What do you want to add?')"><div class="pilihan">
    <button type="button" data-buka="p-baru"><i class="ka"><x-ico n="kotak" s="24" /></i><span><strong>{{ __('One product') }}</strong><small>{{ __('With its own stock and price') }}</small></span><x-ico n="kanan" /></button>
    <a href="{{ route('bundles.create') }}"><i class="kc"><x-ico n="set" s="24" /></i><span><strong>{{ __('Bundle') }}</strong><small>{{ __('Several products sold at one price') }}</small></span><x-ico n="kanan" /></a>
    <a href="{{ route('import', ['kind' => 'products']) }}"><i class="kg"><x-ico n="naik" s="24" /></i><span><strong>{{ __('Import from Excel') }}</strong><small>{{ __('Add or update many products at once') }}</small></span><x-ico n="kanan" /></a>
</div></x-panel>
<x-panel id="p-baru" :title="__('Add product')" wide><form method="post" action="{{ route('products.store') }}" enctype="multipart/form-data">@csrf<x-product-form :gudang="$pilihan" /><div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="silang" />{{ __('Close') }}</button><button class="bt h"><x-ico n="ok" />{{ __('Save product') }}</button></div></form></x-panel>
@foreach ($products->where('bundle', false) as $p)
<x-panel id="p-{{ $p->id }}" :title="__('Edit product')" wide><form method="post" action="{{ route('products.update', $p) }}" enctype="multipart/form-data">@csrf @method('put')<x-product-form :p="$p" :gudang="$pilihan" :rak="$p->stocks->firstWhere('shelf', '!=', null)?->shelf" />@can('admin')<p class="ak-p"><a class="ln" href="{{ route('activity', ['on' => "product.$p->id"]) }}">{{ __('Change history') }}</a></p>@endcan<div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="silang" />{{ __('Close') }}</button><button class="bt h"><x-ico n="ok" />{{ __('Save') }}</button></div></form></x-panel>
@endforeach
@endcan
</x-layout>
