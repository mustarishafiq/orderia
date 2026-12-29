@php
    $ok = $rows->where('status', 'booked');
    $bad = $rows->where('status', 'failed');
    $label = $ok->filter(fn ($s) => $s->awb && $s->label_url);
    $wait = $ok->whereNull('awb');
@endphp
<x-layout :title="__('Courier booking')" at="orders" tab="processing" :back="route('orders', ['tab' => 'processing'])">
@if ($b->unsure())
<section class="kd perlu"><i><x-ico n="amaran" s="22" /></i><div><strong>{{ __('EasyParcel did not confirm this booking') }}</strong><p>{{ $b->canResend() ? __('The parcels may already be booked. Checking again is safe: you will not be charged twice.') : __('Look for these orders in your EasyParcel account. If they are not there, mark them as not booked, then book again.') }}</p></div>
    <form method="post" action="{{ $b->canResend() ? route('shipments.resend', $b) : route('shipments.giveup', $b) }}">@csrf<button class="bt h"><x-ico :n="$b->canResend() ? 'semula' : 'silang'" />{{ $b->canResend() ? __('Check again') : __('Mark as not booked') }}</button></form></section>
@endif
<section class="kd">
    <div class="hasil">
        <i @class(['ikon-b', 'elok' => $ok->isNotEmpty()])><x-ico :n="$ok->isNotEmpty() ? 'lori' : 'amaran'" s="24" /></i>
        <div><h2>{{ trans_choice(':n parcel booked|:n parcels booked', $ok->count(), ['n' => number_format($ok->count())]) }}</h2><p class="kelabu">{{ __('Pickup on :d', ['d' => $b->pickup_on->copy()->locale(app()->getLocale())->translatedFormat('l, j F')]) }}@if ($b->user), {{ __('booked by :n', ['n' => $b->user->name]) }}@endif</p></div>
        <dl class="tiga-n"><div class="ka"><dt>{{ __('Paid') }}</dt><dd>{{ rm($ok->sum('price')) }}</dd></div>@if ($wait->isNotEmpty())<div><dt>{{ __('Waiting for tracking') }}</dt><dd>{{ $wait->count() }}</dd></div>@endif @if ($bad->isNotEmpty())<div class="gagal"><dt>{{ __('Not booked') }}</dt><dd>{{ $bad->count() }}</dd></div>@endif</dl>
    </div>
    <div class="tindak">
        @if ($label->isNotEmpty())<a class="bt h" target="_blank" href="{{ route('shipments.labels', ['batch' => $b->id]) }}"><x-ico n="cetak" />{{ __('Print :n labels', ['n' => $label->count()]) }}</a>@endif
        @if ($ok->isNotEmpty())<form method="post" action="{{ route('shipments.refresh') }}">@csrf @foreach ($ok as $s)<input type="hidden" name="ids[]" value="{{ $s->id }}">@endforeach<button class="bt"><x-ico n="semula" />{{ __('Get courier updates') }}</button></form>@endif
        <a class="bt" href="{{ route('orders', ['tab' => 'processing']) }}"><x-ico n="order" />{{ __('Back to orders') }}</a>
    </div>
</section>
<section class="kd jadual-kd">
    <div class="tb th tb-h" aria-hidden="true"><span>{{ __('Order') }}</span><span>{{ __('Courier and tracking') }}</span><span>{{ __('Status') }}</span><span>{{ __('Price') }}</span></div>
    @foreach ($rows->sortBy(fn ($s) => $s->status === 'failed' ? 0 : 1) as $s)
    <div class="tb tb-h"><div class="hn"><a class="ln" href="{{ route('orders.show', $s->order) }}">#{{ $s->order->number }}</a><span>{{ $s->order->name }}</span></div>
        <div class="hk nk"><x-tanda :c="$s->courierInfo()" s="34" /><div><strong>{{ $s->courierInfo()['name'] }}</strong><span class="kelabu">{{ $s->awb ?: ($s->number ?: __('No tracking yet')) }}</span></div></div>
        <div class="hs"><span class="st {{ $s->tone() }}">{{ $s->stage() }}</span>@if ($s->error)<small>{{ $s->error }}</small>@endif</div>
        <strong class="hp">{{ in_array($s->status, ['failed', 'cancelled']) ? '-' : rm($s->price) }}</strong></div>
    @endforeach
</section>
</x-layout>
