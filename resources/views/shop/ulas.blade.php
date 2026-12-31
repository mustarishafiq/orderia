{{-- Pembeli mengulas barang yang dah sampai, atau mengubah ulasan yang dah dihantar. --}}
@php($ada = $o->reviews->keyBy('product_id'))
@php($nama = \App\Support\ReviewDesk::mask($o->name) ?? __('Buyer'))
<section class="kd ul" id="reviews"><h2>{{ __('How were your items?') }}</h2><p class="kelabu">{{ __('Your name appears as :n, and your review helps other buyers choose.', ['n' => $nama]) }}</p>
<form method="post" action="{{ route('shop.review', [$f->slug, $o->number, $o->slip()]) }}" enctype="multipart/form-data">@csrf
@foreach (\App\Support\ReviewDesk::items($o) as $i)
@php($v = $ada[$i->product_id] ?? null)
@php($k = "r.$i->product_id")
<div @class(['ul-i', 'baru' => ! $v])>
    @if ($i->product->shop && $i->product->active && $f->open)<x-sfoto :f="$f" :p="$i->product" s="56" />@else<span class="pic w{{ $i->id % 5 }}" style="--s: 56px" aria-hidden="true">{{ inisial($i->name) }}</span>@endif
    <div>
        <strong>{{ $i->name }}</strong>@if ($i->variant)<span class="kelabu">{{ $i->variant }}</span>@endif
        @if ($v)
        <div class="ul-a"><x-bintang :n="$v->stars" /><span class="st {{ $v->stage()[1] }}">{{ $v->shown === null ? __('The shop is checking it') : $v->stage()[0] }}</span></div>
        @if ($v->text)<p>{!! nl2br(e($v->text)) !!}</p>@endif
        @if ($v->reply)<div class="ul-b"><strong>{{ __('Reply from :shop', ['shop' => $t->name]) }}</strong><p>{!! nl2br(e($v->reply)) !!}</p></div>@endif
        <details @if (old($k)) open @endif><summary class="bt"><x-ico n="ubah" />{{ __('Change review') }}</summary>
        @endif
        <fieldset class="ul-p"><legend class="sr">{{ __('Stars for :p', ['p' => $i->name]) }}</legend>@foreach ([1 => __('Very poor'), 2 => __('Poor'), 3 => __('Okay'), 4 => __('Pretty good'), 5 => __('Very good')] as $n => $x)<label title="{{ $x }}"><input type="radio" class="sr" name="r[{{ $i->product_id }}][stars]" value="{{ $n }}" @checked((int) old("$k.stars", $v?->stars) === $n) aria-label="{{ trans_choice('1 star|:n stars', $n, ['n' => $n]) }}, {{ $x }}"><i></i><span>{{ $x }}</span></label>@endforeach</fieldset>
        <div class="ul-m"><label class="md"><span>{{ __('Your review') }} <small>{{ __('(optional)') }}</small></span><textarea name="r[{{ $i->product_id }}][text]" rows="3" maxlength="600" placeholder="{{ __('What did you like? What could be better?') }}">{{ old("$k.text", $v?->text) }}</textarea></label>
            <label class="foto"><span class="pic w0" style="--s: 56px" data-lihat aria-hidden="true"><x-ico :n="$v?->photo ? 'ok' : 'foto'" s="24" /></span><span><strong>{{ $v?->photo ? __('Change photo') : __('Add a photo') }}</strong><small>{{ $v?->photo ? __('A photo is already with this review.') : __('Optional, JPG or PNG') }}</small></span><input type="file" name="r[{{ $i->product_id }}][photo]" accept="image/jpeg,image/png,image/webp" data-foto class="sr"></label>
            @if ($v?->photo)<label class="tik"><input type="checkbox" name="r[{{ $i->product_id }}][drop]" value="1"><span>{{ __('Remove the photo') }}</span></label>@endif</div>
        @if ($v)</details>@endif
    </div>
</div>
@endforeach
<button class="bt h besar ul-h"><x-ico n="hantar" />{{ __('Send review') }}</button>
</form></section>
