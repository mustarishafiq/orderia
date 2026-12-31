{{-- Satu produk dalam kedai online. --}}
@props(['f', 'p', 'steps', 'n' => 0, 'nilai' => null])
@php($a = \App\Support\ShopDesk::most($p))
<article @class(['habis' => ! $a])>
    <a href="{{ route('shop.item', [$f->slug, $p->id]) }}"><div class="brg-g"><x-sfoto :f="$f" :p="$p" />@if (! $a)<em class="st s-out">{{ __('Sold out') }}</em>@elseif ($steps[0][2] === 'promo')<em class="st sf-jual">{{ __('Sale') }}</em>@elseif ($p->level() === 'low')<em class="st s-low">{{ __('Almost gone') }}</em>@endif</div>
        <strong>{{ $p->name }}</strong><small>{{ $p->variant }}</small>@if ($nilai)<span class="ul-v"><i class="btg" style="--n: 100%; --s: 15px; width: 15px" aria-hidden="true"></i><b>{{ number_format($nilai[0], 1) }}</b><span class="kelabu"><span class="sr">{{ __('out of 5 stars') }}, </span>({{ number_format($nilai[1]) }})</span></span>@endif</a>
    <div class="hrg-g"><x-harga :steps="$steps" :p="$p" short /></div>
    @if (! $a && $f->open && $f->waits)<div class="ws-b"><a class="bt" href="{{ route('shop.item', [$f->slug, $p->id]) }}" aria-label="{{ __('Tell me when :p is back', ['p' => trim("$p->name $p->variant")]) }}"><x-ico n="loceng" /><span>{{ __('Tell me') }}</span></a></div>
    @else<form method="post" action="{{ route('shop.cart', $f->slug) }}" data-masuk>@csrf<button @class(['bt', 'l' => $a]) name="add[{{ $p->id }}]" value="1" @disabled(! $a) aria-label="{{ __('Add :p to cart', ['p' => trim("$p->name $p->variant")]) }}"><x-ico n="tambah" /><span>{{ __('Add') }}</span><em data-dalam @if (! $n) hidden @endif>{{ $n }}</em></button></form>@endif
</article>
