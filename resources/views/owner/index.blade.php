@php
    use App\Support\Sub;
    $warna = ['free' => 's-off', 'trial' => 'o-ready', 'active' => 'b-ok', 'grace' => 's-low', 'locked' => 's-out'];
@endphp
<x-layout :title="__('Subscriptions')" at="owner">
<x-pemilik-tab t="owner" />
@if (! $o->on)<section class="la-j"><i><x-ico n="mahkota" s="21" /></i><div><strong>{{ __('Subscriptions are off') }}</strong><span>{{ __('Every shop is free with no limits. Check the prices, add how shops pay you, then turn it on.') }}</span></div><a class="bt" href="{{ route('owner.settings') }}"><x-ico n="tetapan" />{{ __('Set it up') }}</a></section>@endif
<div class="by-j la-3">
    <section class="kd"><i class="ka"><x-ico n="kedai" s="22" /></i><div><span>{{ __('Paying shops') }}</span><strong>{{ number_format($n['paid']) }}</strong></div></section>
    <section class="kd"><i class="kc"><x-ico n="semula" s="22" /></i><div><span>{{ __('Income a month') }}</span><strong>{{ rm($rm) }}</strong></div></section>
    <section class="kd"><i class="kb"><x-ico n="duit" s="22" /></i><div><span>{{ __('Received in 30 days') }}</span><strong>{{ rm($jumpa) }}</strong></div></section>
</div>
<section class="kd jadual-kd">
    <form class="cari-baris la-f" role="search"><label class="cari"><x-ico n="cari" /><span class="sr">{{ __('Search shops') }}</span><input type="search" name="search" value="{{ $search }}" placeholder="{{ __('Shop name or e-mail') }}"></label>
        <label><span class="sr">{{ __('Status') }}</span><select name="tab" data-hantar>@foreach (['all' => __('All shops'), 'trial' => __('Free trial'), 'paid' => __('Paying'), 'ended' => __('Ended'), 'free' => __('Free')] as $k => $x)<option value="{{ $k }}" @selected($tab === $k)>{{ $x }} ({{ number_format($n[$k]) }})</option>@endforeach</select></label></form>
    @if ($list->isNotEmpty())<div class="ow th" aria-hidden="true"><span></span><span>{{ __('Shop') }}</span><span>{{ __('Plan') }}</span><span>{{ __('Orders, 30 days') }}</span><span>{{ __('Joined') }}</span></div>@endif
    @forelse ($list as $t)
    @php($s = $sub[$t->id])
    @php($a = $admin[$t->id] ?? null)
    <a class="ow" href="{{ route('owner.shop', $t) }}"><span class="muka w{{ $t->id % 5 }}" style="--s: 42px" aria-hidden="true">{{ inisial($t->name) }}</span>
        <span class="ow-n"><strong>{{ $t->name }}</strong><small>{{ $a?->email ?? '-' }}</small></span>
        <span class="ow-p"><b>{{ $t->blocked_at ? '' : $s->plan?->name }}</b><em class="st {{ $t->blocked_at ? 's-out' : $warna[$s->state] }}">{{ $t->blocked_at ? __('Paused') : $s->name() }}</em>@if ($s->end)<small>{{ $s->end->isFuture() ? __('Until :d', ['d' => tarikh(Sub::last($s->end))]) : __('Ended on :d', ['d' => tarikh(Sub::last($s->end))]) }}</small>@endif</span>
        <span class="ow-o"><b>{{ number_format($order[$t->id] ?? 0) }}</b><small>{{ __('orders') }}</small></span><span class="ow-t">{{ tarikh($t->created_at) }}</span></a>
    @empty<div class="kosong besar"><x-ico n="kedai" s="40" /><strong>{{ $search !== '' ? __('No shops match.') : __('No shops here.') }}</strong></div>@endforelse
    {{ $list->links('pager') }}
</section>
</x-layout>
