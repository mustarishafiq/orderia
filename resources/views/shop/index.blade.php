@php($tapis = $q !== '' || $k !== '')
@php($hero = ! $tapis && $products->currentPage() === 1)
@php($gambar = $f->banner ? $f->photo($f->banner) : ($muka->first() ? $f->photo($muka->first()->photo) : null))
<x-awam :title="$t->name" :t="$t" :f="$f" :n="$n" :jumlah="$jumlah" :kongsi="[$t->name, $f->intro ?: __('See our products and order online.'), $gambar]">
@if ($hero)
<section class="sf-h"><div><h1>{{ $t->name }}</h1>@if ($f->intro)<p>{{ $f->intro }}</p>@endif
    <x-scara :f="$f" /><x-waktu :t="$t" /></div>
    @if ($f->banner)<div class="sf-hg satu"><img src="{{ $f->photo($f->banner) }}" alt=""></div>
    @elseif ($muka->isNotEmpty())<div class="sf-hg">@foreach ($muka as $p)<img src="{{ $f->photo($p->photo) }}" alt="">@endforeach</div>@endif</section>
@else<h1 class="sr">{{ $t->name }}</h1>@endif
<div class="sf-c">
    <form role="search"><label class="cari"><x-ico n="cari" /><span class="sr">{{ __('Search products') }}</span><input type="search" name="search" value="{{ $q }}" placeholder="{{ __('Search products') }}"></label>@if ($k !== '')<input type="hidden" name="category" value="{{ $k }}">@endif</form>
    @if ($kategori->count() > 1)<nav class="cip" aria-label="{{ __('Categories') }}">@foreach ($kategori->prepend('') as $c)<a href="{{ route('shop', array_filter([$f->slug, 'category' => $c, 'search' => $q])) }}" @if ($c === $k) aria-current="page" @endif>{{ $c ?: __('All') }}</a>@endforeach</nav>@endif
</div>
@if ($products->isEmpty())
<section class="kd kosong besar"><x-ico :n="$tapis ? 'cari' : 'kotak'" s="40" /><strong>{{ $tapis ? __('No products match.') : __('No products here yet.') }}</strong>@if ($tapis)<a class="bt" href="{{ route('shop', $f->slug) }}"><x-ico n="kotak" />{{ __('See all products') }}</a>@endif</section>
@else
<div class="sf-g">@foreach ($products as $p)<x-sbrg :f="$f" :p="$p" :steps="$harga[$p->id]" :n="$qty[$p->id] ?? 0" :nilai="$nilai[$p->id] ?? null" />@endforeach</div>
{{ $products->links('pager') }}
@endif
</x-awam>
