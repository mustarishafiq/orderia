{{-- Ulasan pembeli untuk order dari kedai online, atau butang untuk memintanya. --}}
@php($boleh = \App\Support\ReviewDesk::open($o))
@if ($o->from_shop && ($o->reviews->isNotEmpty() || ($boleh && $o->canCall())))
<section class="kd"><h2>{{ __('Reviews') }}</h2>
@forelse ($o->reviews as $v)@if ($loop->first)<div class="ul-l">@endif<a href="{{ route('reviews', ['tab' => $v->shown === null ? 'wait' : ($v->shown ? 'shown' : 'hidden'), 'search' => '#'.$o->number]) }}"><span><strong>{{ $o->items->firstWhere('product_id', $v->product_id)?->name }}</strong><x-bintang :n="$v->stars" s="16" /></span><em class="st {{ $v->stage()[1] }}">{{ $v->stage()[0] }}</em><x-ico n="kanan" s="17" /></a>@if ($loop->last)</div>@endif
@empty<p class="kelabu">{{ __('This buyer has not reviewed yet.') }}</p><a class="bt" href="https://wa.me/{{ $o->phone }}?text={{ rawurlencode(__('Hi :name, thank you for buying from :shop. How were your items? You can leave a review here: :url', ['name' => $o->name, 'shop' => auth()->user()->team->name, 'url' => \App\Support\ShopDesk::link($o).'#reviews'])) }}" target="_blank" rel="noopener"><x-ico n="wa" />{{ __('Ask for a review') }}</a>@endforelse
</section>
@endif
