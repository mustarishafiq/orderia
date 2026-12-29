@php($isi = is_array(old('items')) ? collect(old('items'))->map(fn ($n, $id) => [$id, $n])->values() : ($pick ? collect([[$pick, 1]]) : collect()))
<x-layout :title="__('Move stock')" at="warehouses" :back="route('warehouses')">
<form method="post" action="{{ route('transfers.store') }}" class="gm" data-pindah="{{ $isi->toJson() }}">@csrf<input type="hidden" name="token" value="{{ old('token', Str::random(32)) }}">
    <div class="gl">
        <section class="kd dari-ke"><x-gudang :all="$all" :now="$from" name="from" :label="__('Take from')" /><i class="ikon-g"><x-ico n="kanan" s="20" /></i><x-gudang :all="$all" :now="$to" name="to" :label="__('Move to')" /></section>
        <section class="kd jadual-kd">
            <div class="kh"><h2>{{ __('Products to move') }}</h2><button type="button" class="bt l" data-buka="p-produk"><x-ico n="tambah" />{{ __('Choose products') }}</button></div>
            <div data-baris-b></div>
            <div class="kosong" data-kosong-b><x-ico n="pindah" s="34" /><strong>{{ __('Nothing chosen yet.') }}</strong><p>{{ __('Choose the products, then how many units of each go across.') }}</p></div>
            <template><div class="isi-b"><span class="pic"></span><div><strong></strong><span class="kelabu"></span><button type="button" class="ln" data-semua-u data-n="{{ __('All :n', ['n' => ':n']) }}"></button><span class="tk2-x" data-lebih-u hidden>{{ __('More than there is') }}</span></div>
                <div class="bil"><button type="button" class="bt" data-langkah="-1" aria-label="{{ __('Less') }}"><x-ico n="tolak" /></button><input type="number" min="1" max="9999999" required inputmode="numeric" data-n="{{ __('Quantity') }}"><button type="button" class="bt" data-langkah="1" aria-label="{{ __('More') }}"><x-ico n="tambah" /></button></div>
                <button type="button" class="bt x" data-buang-b data-n="{{ __('Remove') }}"><x-ico n="silang" /></button></div></template>
        </section>
    </div>
    <section class="kd ringkas"><h2>{{ __('Summary') }}</h2>
        <div class="jumlah atas0"><div class="du"><span>{{ __('Products') }}</span><strong data-jenis></strong></div><div class="du"><span>{{ __('Units') }}</span><strong data-unit></strong></div></div>
        <label class="md"><span>{{ __('Note') }} <small>{{ __('(optional)') }}</small></span><input name="note" maxlength="200" placeholder="{{ __('Example: van on Tuesday') }}" value="{{ old('note') }}"></label>
        <label class="tik jarak-a"><input type="checkbox" name="now" value="1" @checked(old('now'))><span>{{ __('The goods are already there') }}<small>{{ __('Otherwise they are on the way, and cannot be sold until they are checked in.') }}</small></span></label>
        <button class="bt h besar jarak-a" data-simpan><x-ico n="pindah" />{{ __('Move stock') }}</button>
    </section>
</form>
<x-panel id="p-produk" :title="__('Choose products')" wide>
    <label class="cari"><x-ico n="cari" /><span class="sr">{{ __('Search products') }}</span><input type="search" data-tapis-b placeholder="{{ __('Product name or SKU') }}"></label>
    <div class="padanan">@foreach ($products as $x)<button type="button" class="pdn" data-id="{{ $x->id }}" data-nama="{{ trim($x->name.' '.$x->variant) }}" data-sku="{{ $x->sku }}" data-stok="{{ $x->stocks->mapWithKeys(fn ($s) => [$s->warehouse_id => max(0, $s->free())])->toJson() }}" data-kata="{{ Str::lower($x->name.' '.$x->variant.' '.$x->sku) }}" aria-pressed="false"><x-pic :p="$x" s="44" /><span><strong>{{ $x->name }}</strong><small>{{ $x->variant ?: $x->sku }}</small></span><b data-ada-p></b><em><x-ico n="ok" s="15" w="3" /></em></button>@endforeach</div>
    <p class="kosong" data-tiada-b hidden>{{ __('No products match.') }}</p>
    <div class="panel-bawah"><button type="button" class="bt h" data-tutup><x-ico n="ok" />{{ __('Done') }}</button></div>
</x-panel>
</x-layout>
