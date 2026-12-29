@php
    $w = fn ($sen) => number_format($sen / 100, 2, '.', '');
    $lines = is_array(old('items')) ? collect(old('items'))->map(fn ($l, $id) => [$id, $l['qty'] ?? 1, $l['cost'] ?? '0.00'])->values() : $p->items->map(fn ($i) => [$i->product_id, $i->qty, $w($i->cost)])->values();
    $pesan = $p->status === 'ordered';
@endphp
<x-layout :title="$p->exists ? __('Edit :n', ['n' => $p->code()]) : __('New purchase')" at="purchases" :back="$p->exists ? route('purchases.show', $p) : route('purchases')">
<form method="post" action="{{ $p->exists ? route('purchases.update', $p) : route('purchases.store') }}" class="gm" data-belian="{{ $lines->toJson() }}">@csrf @if ($p->exists) @method('put') @endif
    <input type="hidden" name="token" value="{{ old('token', Str::random(32)) }}">
    <div class="gl">
        <section class="kd medan2">
            <label class="md">{{ __('Supplier') }}<select name="supplier_id"><option value="">{{ __('Choose a supplier') }}</option>@foreach ($suppliers as $s)<option value="{{ $s->id }}" data-hari="{{ $s->lead_days }}" @selected((int) old('supplier_id', $p->supplier_id) === $s->id)>{{ $s->name }}</option>@endforeach</select></label>
            <label class="md">{{ __('Expected to arrive') }}<input type="date" name="expect_on" value="{{ old('expect_on', $p->expect_on?->toDateString()) }}"></label>
            <x-gudang class="pj" :all="$gudang" :now="$p->warehouse_id" :label="__('Deliver to')" />
            @if ($suppliers->isEmpty())<p class="nota-kos pj"><x-ico n="orang" s="18" /><span>{{ __('You have no suppliers yet.') }} <a class="ln" href="{{ route('suppliers') }}#p-baru">{{ __('Add supplier') }}</a></span></p>@endif
        </section>
        <section class="kd jadual-kd">
            <div class="kh"><h2>{{ __('Products to buy') }}</h2><button type="button" class="bt l" data-buka="p-produk"><x-ico n="tambah" />{{ __('Choose products') }}</button></div>
            <div class="tb tb-i th" aria-hidden="true"><span>{{ __('Product') }}</span><span>{{ __('Quantity') }}</span><span>{{ __('Price per unit') }}</span><span>{{ __('Total') }}</span><span></span></div>
            <div data-baris-b></div>
            <div class="kosong" data-kosong-b><x-ico n="kotak" s="34" /><strong>{{ __('No products chosen yet.') }}</strong></div>
            <template><div class="tb tb-i"><div class="nm"><span class="pic"></span><div><strong></strong><span class="kelabu"></span></div></div>
                <div class="bil"><button type="button" class="bt" data-langkah="-1" aria-label="{{ __('Less') }}"><x-ico n="tolak" /></button><input type="number" min="1" max="999999" required inputmode="numeric" data-n="{{ __('Quantity') }}"><button type="button" class="bt" data-langkah="1" aria-label="{{ __('More') }}"><x-ico n="tambah" /></button></div>
                <label class="hgk"><span>RM</span><input required inputmode="decimal" pattern="[0-9]+(\.[0-9]{1,2})?" data-n="{{ __('Price per unit') }}"><small>{{ __('each') }}</small></label>
                <strong data-jum-b></strong><button type="button" class="bt x" data-buang-b data-n="{{ __('Remove') }}"><x-ico n="silang" /></button></div></template>
        </section>
        <section class="kd"><label class="md"><span>{{ __('Note for the supplier') }} <small>{{ __('(optional)') }}</small></span><textarea name="note" rows="2" maxlength="500">{{ old('note', $p->note) }}</textarea></label></section>
    </div>
    <section class="kd ringkas"><h2>{{ __('Summary') }}</h2>
        <div class="jumlah atas0"><div class="du"><span>{{ __('Units') }}</span><span data-unit-b></span></div><div class="du"><span>{{ __('Products') }}</span><span data-sub-b></span></div>
            <label class="du"><span>{{ __('Shipping (RM)') }}</span><input name="shipping" inputmode="decimal" pattern="[0-9]+(\.[0-9]{1,2})?" value="{{ old('shipping', $w($p->shipping)) }}"></label>
            <div class="du besar"><strong>{{ __('Total') }}</strong><strong data-total-b></strong></div></div>
        <label class="tik"><input type="checkbox" name="recost" value="1" @checked(old('token') ? old('recost') : $p->recost)><span>{{ __('Update product cost') }}<small>{{ __('Averaged with the stock you have, shipping included.') }}</small></span></label>
        <div class="dua-s">@unless ($pesan)<button class="bt h besar" name="then" value="order" data-simpan><x-ico n="hantar" />{{ __('Save and order') }}</button>@endunless
        <button @class(['bt', 'besar', 'h' => $pesan]) data-simpan><x-ico n="{{ $pesan ? 'ok' : 'nota' }}" />{{ $pesan ? __('Save') : __('Save as draft') }}</button></div>
        @unless ($pesan)<p class="kelabu">{{ __('Orderia does not contact the supplier. Send the purchase order by WhatsApp or print it on the next screen.') }}</p>@endunless
    </section>
</form>
<x-panel id="p-produk" :title="__('Choose products')" wide>
    <label class="cari"><x-ico n="cari" /><span class="sr">{{ __('Search products') }}</span><input type="search" data-tapis-b placeholder="{{ __('Product name or SKU') }}"></label>
    <div class="padanan">@foreach ($products as $x)<button type="button" class="pdn" data-id="{{ $x->id }}" data-nama="{{ trim($x->name.' '.$x->variant) }}" data-sku="{{ $x->sku }}" data-kos="{{ $w($x->buy) }}" data-kata="{{ Str::lower($x->name.' '.$x->variant.' '.$x->sku) }}" aria-pressed="false"><x-pic :p="$x" s="44" /><span><strong>{{ $x->name }}</strong><small>{{ $x->variant ? $x->variant.', ' : '' }}{{ __(':n can be sold', ['n' => number_format($x->free())]) }}</small></span><b>{{ rm($x->buy) }}</b><em><x-ico n="ok" s="15" w="3" /></em></button>@endforeach</div>
    <p class="kosong" data-tiada-b @if ($products->isNotEmpty()) hidden @endif>{{ __('No products match.') }}</p>
    <div class="panel-bawah"><button type="button" class="bt h" data-tutup><x-ico n="ok" />{{ __('Done') }}</button></div>
</x-panel>
</x-layout>
