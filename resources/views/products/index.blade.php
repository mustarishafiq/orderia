<x-layout :title="__('Products')" at="products">
<section class="kd jadual-kd">
    <div class="tabs">@foreach ($tabs as $k => [$n, $b])<a href="{{ route('products', array_filter(['tab' => $k === 'all' ? null : $k, 'search' => $search])) }}" @if ($tab === $k) aria-current="page" @endif>{{ $n }}<em>{{ number_format($b) }}</em></a>@endforeach</div>
    <form class="cari-baris" role="search">@if ($tab !== 'all')<input type="hidden" name="tab" value="{{ $tab }}">@endif
        <label class="cari"><x-ico n="cari" /><span class="sr">{{ __('Search products') }}</span><input type="search" name="search" value="{{ $search }}" placeholder="{{ __('Product name, SKU or shelf') }}"></label>
        @can('admin')<button type="button" class="bt h rk" data-buka="p-baru"><x-ico n="tambah" /><span>{{ __('Add product') }}</span></button>@endcan</form>
    @if ($products->isNotEmpty())
    <div class="tb tp th" aria-hidden="true"><span>{{ __('Product') }}</span><span>{{ __('Price') }}</span><span>{{ __('Cost') }}</span><span>{{ __('Can be sold') }}</span><span>{{ __('Status') }}</span><span></span></div>
    @endif
    @forelse ($products as $p)
    <div class="tb tp"><div class="nm"><x-pic :p="$p" /><div><strong>{{ $p->name }}</strong><span class="kelabu">{{ $p->variant ? $p->variant.', ' : '' }}{{ $p->sku }}{{ $p->shelf ? ', '.__('shelf :s', ['s' => $p->shelf]) : '' }}</span></div></div><strong class="hg">{{ rm($p->price) }}</strong><span class="ks">@can('admin'){{ rm($p->cost) }}@else-@endcan</span><strong class="bj"><small>{{ __('Can be sold') }} </small>{{ number_format($p->free()) }}<span> {{ __('units') }}</span></strong><span class="lv"><span class="st s-{{ $p->active ? $p->level() : 'off' }}">{{ $p->active ? $p->levelName() : __('Not sold') }}</span></span><span class="ak">@can('admin')<button type="button" class="bt" data-buka="p-{{ $p->id }}"><x-ico n="ubah" /><span>{{ __('Edit') }}</span></button>@endcan</span></div>
    @empty
    <div class="kosong besar"><x-ico n="kotak" s="40" /><strong>{{ $search || $tab !== 'all' ? __('No products match.') : __('No products yet.') }}</strong>@if (! $search && $tab === 'all')@can('admin')<button type="button" class="bt h" data-buka="p-baru"><x-ico n="tambah" />{{ __('Add your first product') }}</button>@endcan @endif</div>
    @endforelse
    {{ $products->links('pager') }}
</section>
@can('admin')
<x-panel id="p-baru" :title="__('Add product')" wide><form method="post" action="{{ route('products.store') }}" enctype="multipart/form-data">@csrf<x-product-form /><div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="silang" />{{ __('Close') }}</button><button class="bt h"><x-ico n="ok" />{{ __('Save product') }}</button></div></form></x-panel>
@foreach ($products as $p)
<x-panel id="p-{{ $p->id }}" :title="__('Edit product')" wide><form method="post" action="{{ route('products.update', $p) }}" enctype="multipart/form-data">@csrf @method('put')<x-product-form :p="$p" /><div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="silang" />{{ __('Close') }}</button><button class="bt h"><x-ico n="ok" />{{ __('Save') }}</button></div></form></x-panel>
@endforeach
@endcan
</x-layout>
