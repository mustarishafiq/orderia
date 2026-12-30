@php($isi = is_array(old('parts')) ? collect(old('parts'))->map(fn ($n, $id) => [$id, $n])->values() : ($p->exists ? $p->parts->map(fn ($x) => [$x->id, $x->pivot->qty]) : collect()))
<x-layout :title="$p->exists ? __('Edit bundle') : __('New bundle')" at="products" :back="route('products', $p->exists ? ['tab' => 'bundle'] : [])">
@if ($products->isEmpty())
<section class="kd kosong besar"><x-ico n="kotak" s="40" /><strong>{{ __('No products to put in a bundle yet.') }}</strong><p>{{ __('Add the products first, then combine them here.') }}</p><a class="bt h" href="{{ route('products') }}#p-baru"><x-ico n="tambah" />{{ __('Add product') }}</a></section>
@else
<form method="post" action="{{ $p->exists ? route('bundles.update', $p) : route('bundles.store') }}" enctype="multipart/form-data" class="gm" data-bundle="{{ $isi->toJson() }}">@csrf @if ($p->exists) @method('put') @endif
    <div class="gl">
        <section class="kd jadual-kd">
            <div class="kh"><h2>{{ __('What is inside') }}</h2><button type="button" class="bt l" data-buka="p-produk"><x-ico n="tambah" />{{ __('Choose products') }}</button></div>
            <div data-baris-b></div>
            <div class="kosong" data-kosong-b><x-ico n="set" s="34" /><strong>{{ __('Nothing inside yet.') }}</strong><p>{{ __('Choose the products and how many of each go into one bundle.') }}</p></div>
            <template><div class="isi-b"><span class="pic"></span><div><strong></strong><span class="kelabu"></span></div>
                <div class="bil"><button type="button" class="bt" data-langkah="-1" aria-label="{{ __('Less') }}"><x-ico n="tolak" /></button><input type="number" min="1" max="999" required inputmode="numeric" data-n="{{ __('Quantity') }}"><button type="button" class="bt" data-langkah="1" aria-label="{{ __('More') }}"><x-ico n="tambah" /></button></div>
                <button type="button" class="bt x" data-buang-b data-n="{{ __('Remove') }}"><x-ico n="silang" /></button></div></template>
        </section>
        <section class="kd"><h2>{{ __('Bundle details') }}</h2><x-product-form :p="$p->exists ? $p : null" bundle /></section>
    </div>
    <section class="kd ringkas"><h2>{{ __('Summary') }}</h2>
        <div class="jumlah atas0">
            <div class="du"><span>{{ __('Bought separately') }}</span><span data-asing></span></div>
            <div class="du"><span>{{ __('Bundle price') }}</span><strong data-harga-b></strong></div>
            <div class="du" data-jimat-b><span data-lebih="{{ __('Costs more than separately') }}">{{ __('Customer saves') }}</span><strong></strong></div>
            <div class="du"><span>{{ __('Cost of the goods') }}</span><span data-kos-b></span></div>
            <div class="du besar"><strong data-rugi="{{ __('Loss per bundle') }}">{{ __('Profit per bundle') }}</strong><strong data-untung-b></strong></div></div>
        <p class="nota-kos hijau" data-ada-b><x-ico n="stok" s="18" /><span><b data-boleh-b></b> {{ __('bundles can be sold with the stock you have now.') }}</span></p>
        <button class="bt h besar" data-simpan><x-ico n="ok" />{{ __('Save bundle') }}</button>
        @if ($p->exists)<p class="kelabu">{{ __('Orders already made keep the old contents.') }}</p>@endif
    </section>
</form>
<x-panel id="p-produk" :title="__('Choose products')" wide>
    <label class="cari"><x-ico n="cari" /><span class="sr">{{ __('Search products') }}</span><input type="search" data-tapis-b placeholder="{{ __('Product name or SKU') }}"></label>
    <div class="padanan">@foreach ($products as $x)<button type="button" class="pdn" data-id="{{ $x->id }}" data-nama="{{ trim($x->name.' '.$x->variant) }}" data-sku="{{ $x->sku }}, {{ rm($x->price) }}" data-harga="{{ $x->price }}" data-kos="{{ $x->cost }}" data-ada="{{ $gudang->map(fn ($w) => max(0, $x->freeAt($w)))->toJson() }}" data-kata="{{ Str::lower($x->name.' '.$x->variant.' '.$x->sku) }}" aria-pressed="false"><x-pic :p="$x" s="44" /><span><strong>{{ $x->name }}</strong><small>{{ $x->variant ? $x->variant.', ' : '' }}{{ __(':n can be sold', ['n' => number_format($x->free())]) }}</small></span><b>{{ rm($x->price) }}</b><em><x-ico n="ok" s="15" w="3" /></em></button>@endforeach</div>
    <p class="kosong" data-tiada-b hidden>{{ __('No products match.') }}</p>
    <div class="panel-bawah"><button type="button" class="bt h" data-tutup><x-ico n="ok" />{{ __('Done') }}</button></div>
</x-panel>
@endif
</x-layout>
