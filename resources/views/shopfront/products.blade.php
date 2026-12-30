<x-layout :title="__('Products in the shop')" at="shopfront" :back="route('shopfront')">
<section class="kd jadual-kd">
    <nav class="tabs" aria-label="{{ __('Products') }}">@foreach ($tabs as $k => [$n, $c])<a href="{{ route('shopfront.products', ['tab' => $k]) }}" @if ($tab === $k) aria-current="page" @endif>{{ $n }} <em>{{ number_format($c) }}</em></a>@endforeach</nav>
    <div class="sf-ca"><form class="cari-baris" role="search"><input type="hidden" name="tab" value="{{ $tab }}"><label class="cari"><x-ico n="cari" /><span class="sr">{{ __('Search products') }}</span><input type="search" name="search" value="{{ $search }}" placeholder="{{ __('Product name or SKU') }}"></label></form>
        @if ($tabs['all'][0] && $tabs['all'][1])<form method="post" action="{{ route('shopfront.all') }}">@csrf @method('put')@php($buka = $tabs['hidden'][1] > 0)<button class="bt" name="shop" value="{{ $buka ? 1 : 0 }}"><x-ico :n="$buka ? 'mata' : 'silang'" />{{ $buka ? __('Show all') : __('Hide all') }}</button></form>@endif</div>
    @forelse ($products as $p)
    <div @class(['sf-pr', 'tak' => ! $p->shop])><x-pic :p="$p" s="52" /><div><strong>{{ $p->name }}</strong><span class="kelabu">{{ $p->variant ?: $p->sku }}</span></div>
        <div class="sf-kt">@if ($p->category)<span class="st b-ok">{{ $p->category }}</span>@endif @if ($p->level() === 'out')<span class="st s-out">{{ __('Out of stock') }}</span>@endif</div>
        <b>{{ rm($p->price) }}</b>
        <button type="button" class="bt" data-buka="p-b{{ $p->id }}" aria-label="{{ __('Edit :n', ['n' => $p->name]) }}"><x-ico n="ubah" /></button>
        <form method="post" action="{{ route('shopfront.one', $p) }}">@csrf @method('put')<input type="hidden" name="flip" value="1"><label class="suis" title="{{ __('Show in the shop') }}"><input type="checkbox" role="switch" name="shop" value="1" data-hantar @checked($p->shop) aria-label="{{ __('Show :p in the shop', ['p' => trim("$p->name $p->variant")]) }}"></label></form></div>
    @empty<div class="kosong besar"><x-ico :n="$search !== '' ? 'cari' : 'kotak'" s="40" /><strong>{{ $search !== '' ? __('No products match.') : ($tab === 'hidden' ? __('Nothing is hidden.') : __('Nothing is shown yet.')) }}</strong></div>@endforelse
    {{ $products->links('pager') }}
</section>
<datalist id="kategori">@foreach ($kategori as $k)<option value="{{ $k }}"></option>@endforeach</datalist>
@foreach ($products as $p)<x-panel id="p-b{{ $p->id }}" :title="$p->name"><form method="post" action="{{ route('shopfront.one', $p) }}">@csrf @method('put')
    <label class="md"><span>{{ __('Category') }} <small>{{ __('(optional)') }}</small></span><input name="category" maxlength="40" list="kategori" autocomplete="off" placeholder="{{ __('Example: Sambal') }}" value="{{ $p->category }}"></label>
    <label class="md"><span>{{ __('Description') }} <small>{{ __('(optional)') }}</small></span><textarea name="about" rows="5" maxlength="1000" placeholder="{{ __('Ingredients, how long it keeps, size and so on.') }}">{{ $p->about }}</textarea></label>
    <div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="silang" />{{ __('Close') }}</button><button class="bt h"><x-ico n="ok" />{{ __('Save') }}</button></div></form></x-panel>@endforeach
</x-layout>
