@php($tabs = ['all' => __('All'), 'open' => __('In progress'), 'done' => __('Delivered'), 'off' => __('Cancelled')] + ($n['fix'] ? ['fix' => __('Incomplete address')] : []))
<x-layout :title="__('My orders')" at="orders">
<section class="kd jadual-kd">
    <nav class="tabs" aria-label="{{ __('Order status') }}">@foreach ($tabs as $k => $t)<a @class(['merah' => $k === 'fix']) href="{{ route('my.orders', $k === 'all' ? [] : ['tab' => $k]) }}" @if ($tab === $k) aria-current="page" @endif>{{ $t }}<em>{{ number_format($n[$k]) }}</em></a>@endforeach</nav>
    <form class="cari-baris" role="search">@if ($tab !== 'all')<input type="hidden" name="tab" value="{{ $tab }}">@endif<label class="cari"><x-ico n="cari" /><span class="sr">{{ __('Search orders') }}</span><input type="search" name="search" value="{{ $search }}" placeholder="{{ __('Order number, name, phone or product') }}"></label></form>
    @if ($orders->isNotEmpty())<div class="odj th" aria-hidden="true"><span></span><span>{{ __('Buyer') }}</span><span>{{ __('Products') }}</span><span>{{ __('Status') }}</span><span>{{ __('Total') }}</span></div>@include('my.baris')
    @else<div class="kosong besar"><x-ico :n="$search !== '' ? 'cari' : 'order'" s="40" /><strong>{{ $search !== '' ? __('No orders match.') : __('No orders here.') }}</strong>@if ($search !== '')<p>{{ __('Try another word.') }}</p>@else<a class="bt h" href="{{ route('my.create') }}"><x-ico n="tambah" />{{ __('New order') }}</a>@endif</div>@endif
    {{ $orders->links('pager') }}
</section>
</x-layout>
