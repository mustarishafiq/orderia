<x-layout :title="__('Products')" at="products">
<section class="kd jadual-kd">
    <form class="cari-baris" role="search"><label class="cari"><x-ico n="cari" /><span class="sr">{{ __('Search products') }}</span><input type="search" name="search" value="{{ $search }}" placeholder="{{ __('Product name or SKU') }}"></label></form>
    <div class="brg">@forelse ($products as $p)
        @php($r = \App\Support\Commission::rate($s, $p, $team))
        <article><div class="brg-g">@if ($p->photo)<img src="{{ gambar($p->photo) }}" alt="" loading="lazy">@else<span class="w{{ $p->id % 5 }}" aria-hidden="true">{{ inisial($p->name) }}</span>@endif @if ($p->level() !== 'ok')<em class="st s-{{ $p->level() }}">{{ $p->levelName() }}</em>@endif</div>
            <strong>{{ $p->name }}</strong><small>{{ $p->variant ?: $p->sku }}</small>
            <div class="brg-h"><span class="hrg-g"><x-harga :steps="$harga[$p->id]" :p="$p" /></span>@if ($r->com_value)<span>{{ __('You earn :rm', ['rm' => rm($r->com_kind === 'unit' ? $r->com_value : (int) round($harga[$p->id][0][1] * $r->com_value / 10000))]) }}</span>@endif</div></article>
    @empty<div class="kosong besar"><x-ico n="kotak" s="40" /><strong>{{ $search !== '' ? __('No products match.') : __('The shop has no products for sale yet.') }}</strong></div>@endforelse</div>
    {{ $products->links('pager') }}
</section>
</x-layout>
