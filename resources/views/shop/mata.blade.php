{{-- Mata ganjaran pembeli. Baki dan kod hanya muncul selepas order ni selesai. --}}
@php($p = $mata->p)
<section class="kd mg-k" id="points">
@if (! $mata->done)
    <div class="mg-a"><i><x-ico n="ganjar" s="26" /></i><div><h2>{{ trans_choice('You will get :n point|You will get :n points', $mata->gain, ['n' => number_format($mata->gain)]) }}</h2><p class="kelabu">{{ __('They are added when this order is completed. Come back to this page to use them.') }}</p></div></div>
@else
    <div class="mg-a"><i><x-ico n="ganjar" s="26" /></i><div><h2>{{ trans_choice('You have :n point|You have :n points', $mata->c->points, ['n' => number_format($mata->c->points)]) }}</h2><p class="kelabu">{{ $mata->gain > 0 ? trans_choice(':n point came from this order.|:n points came from this order.', $mata->gain, ['n' => number_format($mata->gain)]).' ' : '' }}{{ __(':n points are worth RM1.', ['n' => number_format($p->value)]) }}</p></div></div>
    @foreach ($mata->codes as $k)
    <div class="mg-c"><div><strong class="kod-t">{{ $k->code }}</strong><span>{{ __(':x off, valid until :d', ['x' => $k->offText(), 'd' => tarikh($k->ends_on)]) }}</span></div>
        <div class="mg-b"><button type="button" class="bt h" data-salin="{{ $k->code }}"><x-ico n="salin" /><span>{{ __('Copy') }}</span></button>
        <form method="post" action="{{ route('shop.points', [$f->slug, $o->number, $o->slip()]) }}">@csrf<button class="bt" name="undo" value="{{ $k->id }}"><x-ico n="pulang" />{{ __('Turn back into points') }}</button></form></div></div>
    @endforeach
    @if ($mata->codes->isNotEmpty())<p class="kelabu mg-n">{{ __('Type the code at checkout or show it at the counter, with the phone number of this order. It needs products worth at least the same amount.') }}</p>@endif
    @if ($mata->most)
    @if ($mata->codes->isNotEmpty())<details class="mg-d" @if ($errors->has('rm')) open @endif><summary><x-ico n="bawah" s="18" />{{ __('Exchange more points') }}</summary>@endif
    <x-tukar-mata :url="route('shop.points', [$f->slug, $o->number, $o->slip()])" :p="$p" :c="$mata->c" :most="$mata->most"><button @class(['bt', 'h' => $mata->codes->isEmpty()])><x-ico n="tag" />{{ __('Exchange for a code') }}</button></x-tukar-mata>
    @if ($mata->codes->isNotEmpty())</details>@endif
    @elseif ($mata->codes->isEmpty())
    @php($cukup = max(1, min(100, (int) round(max(0, $mata->c->points) / max($p->min, $p->value) * 100))))
    <div class="mg-p"><i role="presentation"><b style="width:{{ $cukup }}%"></b></i><span>{{ __('Exchange them for a discount from :n points.', ['n' => number_format(max($p->min, $p->value))]) }}</span></div>
    @endif
    @if ($p->months)<p class="kelabu mg-n">{{ __('Points are kept as long as you buy at least once every :n months.', ['n' => $p->months]) }}</p>@endif
@endif
@error('rm')<p class="kp-s">{{ $message }}</p>@enderror
</section>
