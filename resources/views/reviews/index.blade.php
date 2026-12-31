@php($aktif = (int) (bool) $stars)
@php($tapis = $q !== '' || $stars || $on)
<x-layout :title="__('Reviews')" at="reviews">
<div class="g2 ul-g">
<section class="kd jadual-kd">
    <nav class="tabs" aria-label="{{ __('Reviews') }}">@foreach ($tabs as $k => [$n, $c])<a href="{{ route('reviews', array_filter(['tab' => $k, 'product' => $on?->id, 'stars' => $stars, 'search' => $q])) }}" @if ($tab === $k) aria-current="page" @endif>{{ $n }} <em>{{ number_format($c) }}</em></a>@endforeach</nav>
    @if ($on)<div class="ul-f"><span>{{ __('Reviews for :p', ['p' => trim("$on->name $on->variant")]) }}</span><a class="bt" href="{{ route('reviews', ['tab' => $tab]) }}"><x-ico n="semula" />{{ __('Show everything') }}</a></div>
    @else
    <form class="cari-baris ul-c" role="search"><input type="hidden" name="tab" value="{{ $tab }}"><label class="cari"><x-ico n="cari" /><span class="sr">{{ __('Search reviews') }}</span><input type="search" name="search" value="{{ $q }}" placeholder="{{ __('Product, buyer or order') }}"></label>
        <select name="stars" aria-label="{{ __('Stars') }}" data-hantar @class(['pilih' => $stars])><option value="">{{ __('Stars') }}</option>@foreach ([5, 4, 3, 2, 1] as $n)<option value="{{ $n }}" @selected($stars === $n)>{{ trans_choice('1 star|:n stars', $n, ['n' => $n]) }}</option>@endforeach</select></form>
    @endif
    @if ($tab === 'wait' && $rows->count() > 1)<form method="post" action="{{ route('reviews.many') }}" class="ul-n">@csrf<input type="hidden" name="until" value="{{ now()->timestamp }}">@foreach ($rows as $v)<input type="hidden" name="ids[]" value="{{ $v->id }}">@endforeach<span class="kelabu">{{ __('Read them all on this page?') }}</span><button class="bt l"><x-ico n="ok" />{{ __('Show all :n', ['n' => $rows->count()]) }}</button></form>@endif
    @forelse ($rows as $v)
    <article class="ul-r">
        <x-pic :p="$v->product" s="52" />
        <div>
            <div class="ul-t"><strong>{{ $v->product->name }}</strong><span class="kelabu">{{ $v->product->variant }}</span></div>
            <div class="ul-a"><x-bintang :n="$v->stars" /><span class="kelabu">{{ $v->order->name }}, <a class="ln" href="{{ route('orders.show', $v->order) }}">#{{ $v->order->number }}</a>, <span class="nw">{{ bila($v->sent_at) }}</span></span></div>
            @if ($v->text)<p>{!! nl2br(e($v->text)) !!}</p>@endif
            @if ($v->photo)<a class="ul-x" href="{{ gambar($v->photo) }}" target="_blank" aria-label="{{ __('Open the photo') }}"><img src="{{ gambar($v->photo) }}" alt="" loading="lazy"></a>@endif
            @if ($v->reply)<div class="ul-b"><strong>{{ __('Your reply') }}</strong><p>{!! nl2br(e($v->reply)) !!}</p></div>@endif
            <div class="ul-k"><form method="post" action="{{ route('reviews.update', $v) }}">@csrf @method('put')
                @if ($v->shown !== true)<button @class(['bt', 'h' => $v->shown === null]) name="shown" value="1"><x-ico n="mata" />{{ __('Show') }}</button>@endif
                @if ($v->shown !== false)<button class="bt" name="shown" value="0"><x-ico n="silang" />{{ __('Hide') }}</button>@endif</form>
                <button type="button" class="bt" data-buka="p-j{{ $v->id }}"><x-ico :n="$v->reply ? 'ubah' : 'chat'" />{{ $v->reply ? __('Edit reply') : __('Reply') }}</button></div>
        </div>
    </article>
    @empty<div class="kosong besar"><x-ico :n="$tapis ? 'cari' : 'bintang'" s="40" /><strong>{{ $tapis ? __('No reviews match.') : ['wait' => __('No reviews to check.'), 'shown' => __('No reviews in the shop yet.'), 'hidden' => __('Nothing is hidden.')][$tab] }}</strong>@if (! $tapis && $tab === 'wait')<p>{{ $f?->reviews ? __('Buyers can review once their online shop order arrives.') : __('Reviews are turned off in Online shop.') }}</p>@endif</div>@endforelse
    {{ $rows->links('pager') }}
</section>
<div class="gl">
<section class="kd"><h2>{{ __('Your rating') }}</h2>
    @if ($s['n'])<x-taburan :s="$s" />@else<p class="kelabu">{{ __('The rating appears after you show the first review.') }}</p>@endif
    <p class="ul-w"><x-ico n="nota" s="18" /><span>{{ __('The rating counts only reviews you show. Hide the rude ones and those with personal details, but keep honest complaints: a reply earns more trust.') }}</span></p>
</section>
@if ($low->isNotEmpty())<section class="kd"><h2>{{ __('Products rated below 4') }}</h2><div class="ul-l">@foreach ($low as $x)@php($p = $barang[$x->product_id])<a href="{{ route('reviews', ['product' => $p->id]) }}"><x-pic :p="$p" s="44" /><span><strong>{{ $p->name }}</strong><small>{{ trans_choice('1 review|:n reviews', $x->n, ['n' => number_format($x->n)]) }}</small></span><b>{{ number_format($x->a, 1) }}</b><x-ico n="kanan" s="17" /></a>@endforeach</div></section>@endif
</div></div>
@foreach ($rows as $v)<x-panel id="p-j{{ $v->id }}" :title="__('Reply to :n', ['n' => $v->who()])"><form method="post" action="{{ route('reviews.update', $v) }}">@csrf @method('put')
    <div class="ul-q"><x-bintang :n="$v->stars" />@if ($v->text)<p>{{ $v->text }}</p>@endif</div>
    <label class="md">{{ __('Your reply') }}<textarea name="reply" rows="4" maxlength="400" placeholder="{{ __('Thank the buyer, or say how you will fix it.') }}">{{ $v->reply }}</textarea><small>{{ __('Everyone sees it under the review in the shop.') }}</small></label>
    <div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="silang" />{{ __('Close') }}</button><button class="bt h"><x-ico n="ok" />{{ __('Save') }}</button></div></form></x-panel>@endforeach
</x-layout>
