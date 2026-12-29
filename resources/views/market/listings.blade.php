@php $tapis = array_filter(['show' => $show === 'all' ? null : $show, 'shop' => $shop, 'search' => $search]); @endphp
<x-layout :title="__('Marketplace')" at="market">
<section class="kd jadual-kd">@include('market.atas', ['tab' => 'listings'])
    <form class="cari-baris padan-c" role="search">
        <label class="cari"><x-ico n="cari" /><span class="sr">{{ __('Search listings') }}</span><input type="search" name="search" value="{{ $search }}" placeholder="{{ __('Listing name or SKU') }}"></label>
        <div class="tapisan2"><select name="show" data-hantar aria-label="{{ __('Show') }}">@foreach (['all' => __('All listings'), 'loose' => __('Not matched'), 'linked' => __('Matched'), 'error' => __('Stock refused')] as $k => $n)<option value="{{ $k }}" @selected($show === $k)>{{ $n }}</option>@endforeach</select>@if ($shops->count() > 1)<select name="shop" data-hantar aria-label="{{ __('Shop') }}"><option value="">{{ __('All shops') }}</option>@foreach ($shops as $s)<option value="{{ $s->id }}" @selected($shop === $s->id)>{{ $s->name }}, {{ $s->info()['name'] }}</option>@endforeach</select>@endif</div>
        @if ($loose > 1)<button type="button" class="bt l" data-buka="p-semua"><x-ico n="tambah" />{{ __('Create all products') }}</button>@endif
    </form>
    @if ($rows->isNotEmpty())<div class="tb tb-m th" aria-hidden="true"><span>{{ __('Listing') }}</span><span>{{ __('Price') }}</span><span>{{ __('Product in Orderia') }}</span><span>{{ __('Stock') }}</span><span></span></div>@endif
    @forelse ($rows as $l)
    <div class="tb tb-m">
        <div class="nm">@if ($l->photo)<img class="pic" src="{{ $l->photo }}" alt="" width="48" height="48" style="--s: 48px" loading="lazy" referrerpolicy="no-referrer">@else<x-pic :p="$l->product" :name="$l->name" s="48" />@endif<div><strong>{{ $l->name }}</strong><span class="kelabu">{{ $l->variant ? $l->variant.', ' : '' }}{{ $l->sku ?: __('No SKU') }}</span></div></div>
        <strong class="mh">{{ rm($l->price) }}</strong>
        <div class="mp">@if ($p = $l->product)<x-ico n="ok" s="18" /><div><strong>{{ $p->name }}</strong><span class="kelabu">{{ $p->variant ? $p->variant.', ' : '' }}{{ $p->sku }}</span></div>@else<span class="st s-out">{{ __('Not matched') }}</span>@endif</div>
        <div class="ms"><span><small>{{ $l->shop->info()['name'] }}</small> {{ number_format($l->stock) }}</span>@if ($p)<span @class(['kelabu' => max(0, $p->free()) === $l->stock, 'lain' => max(0, $p->free()) !== $l->stock])><small>Orderia</small> {{ number_format(max(0, $p->free())) }}</span>@endif @if ($l->error)<small class="turun">{{ $l->error }}</small>@endif</div>
        <div class="ma">@if ($p)<button type="button" class="bt" data-padan="{{ route('market.link', $l) }}" data-nama="{{ $l->name }}{{ $l->variant ? ', '.$l->variant : '' }}" data-kini="{{ $p->id }}"><x-ico n="ubah" />{{ __('Change match') }}</button>@else<button type="button" class="bt h" data-padan="{{ route('market.link', $l) }}" data-nama="{{ $l->name }}{{ $l->variant ? ', '.$l->variant : '' }}"><x-ico n="sambung" />{{ __('Match') }}</button><form method="post" action="{{ route('market.make') }}">@csrf<button class="bt" name="id" value="{{ $l->id }}"><x-ico n="tambah" />{{ __('Create') }}</button></form>@endif</div>
    </div>
    @empty
    <div class="kosong besar"><x-ico :n="$tapis ? 'cari' : 'kotak'" s="40" /><strong>{{ $show === 'loose' && ! $search ? __('Every listing is matched.') : ($tapis ? __('No listings match.') : __('No listings yet.')) }}</strong>@if (! $tapis)<p>{{ __('Connect a shop first, and its products show up here.') }}</p><a class="bt h" href="{{ route('market') }}"><x-ico n="sambung" />{{ __('Shops') }}</a>@endif</div>
    @endforelse
    {{ $rows->links('pager') }}
</section>
<x-panel id="p-padan" :title="__('Match with a product')"><form method="post">@csrf @method('put')
    <p><strong data-iklan></strong></p>
    <label class="cari"><x-ico n="cari" /><span class="sr">{{ __('Search products') }}</span><input type="search" data-tapis-produk placeholder="{{ __('Product name or SKU') }}"></label>
    <div class="padanan">@foreach ($products as $p)<label class="pdn" data-kata="{{ Str::lower("$p->name $p->variant $p->sku") }}"><input type="radio" name="product" value="{{ $p->id }}" required><x-pic :p="$p" s="42" /><span><strong>{{ $p->name }}</strong><small>{{ $p->variant ? $p->variant.', ' : '' }}{{ $p->sku }}</small></span></label>@endforeach<p class="kelabu" data-tiada-p @if ($products->isNotEmpty()) hidden @endif>{{ __('No products match.') }}</p></div>
    <div class="panel-bawah"><button class="bt x" name="product" value="" formnovalidate data-lepas hidden><x-ico n="silang" />{{ __('Remove match') }}</button><button type="button" class="bt" data-tutup><x-ico n="kiri" />{{ __('Go back') }}</button><button class="bt h"><x-ico n="ok" />{{ __('Match') }}</button></div></form></x-panel>
@if ($loose > 1)
<x-panel id="p-semua" :title="__('Create :n products?', ['n' => number_format($loose)])"><form method="post" action="{{ route('market.make') }}">@csrf
    <p>{{ __('Every unmatched listing becomes a product with the same name, SKU, price and stock. You can add the cost and photo later.') }}</p>
    <p class="nota-kos"><x-ico n="amaran" s="18" /><span>{{ __('If some of these are already products here, match them first so they are not doubled.') }}</span></p>
    <div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="kiri" />{{ __('Go back') }}</button><button class="bt h"><x-ico n="tambah" />{{ __('Create products') }}</button></div></form></x-panel>
@endif
</x-layout>
