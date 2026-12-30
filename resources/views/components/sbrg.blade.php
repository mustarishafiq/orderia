{{-- Satu produk dalam kedai online. --}}
@props(['f', 'p', 'steps', 'n' => 0])
@php($a = \App\Support\ShopDesk::most($p))
<article @class(['habis' => ! $a])>
    <a href="{{ route('shop.item', [$f->slug, $p->id]) }}"><div class="brg-g"><x-sfoto :f="$f" :p="$p" />@if (! $a)<em class="st s-out">{{ __('Sold out') }}</em>@elseif ($steps[0][2] === 'promo')<em class="st sf-jual">{{ __('Sale') }}</em>@elseif ($p->level() === 'low')<em class="st s-low">{{ __('Almost gone') }}</em>@endif</div>
        <strong>{{ $p->name }}</strong><small>{{ $p->variant }}</small></a>
    <div class="hrg-g"><x-harga :steps="$steps" :p="$p" short /></div>
    <form method="post" action="{{ route('shop.cart', $f->slug) }}" data-masuk>@csrf<button @class(['bt', 'l' => $a]) name="add[{{ $p->id }}]" value="1" @disabled(! $a) aria-label="{{ __('Add :p to cart', ['p' => trim("$p->name $p->variant")]) }}"><x-ico n="tambah" /><span>{{ __('Add') }}</span><em data-dalam @if (! $n) hidden @endif>{{ $n }}</em></button></form>
</article>
