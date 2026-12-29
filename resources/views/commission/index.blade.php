@php($usual = \App\Support\Commission::say(\App\Support\Commission::usual($team)))
<x-layout :title="__('Commission')" at="commission">
<section class="kd jadual-kd">
    @include('commission.atas', ['tab' => 'sellers'])
    @if (! $any)
    <div class="kosong besar"><x-ico n="komisen" s="40" /><strong>{{ __('Who brings in the sales?') }}</strong><p>{{ __('Add your agents and sales staff. Every order can then carry a seller, and the commission is worked out for you.') }}</p><button type="button" class="bt h" data-buka="p-baru"><x-ico n="tambah" />{{ __('Add seller') }}</button></div>
    @else
    <div class="tempoh km-w">@include('commission.bulan')<a class="bt eksp" href="{{ route('commission.csv', ['month' => $m->format('Y-m')]) }}"><x-ico n="turun" /><span>{{ __('Export') }}</span></a><button type="button" class="bt h" data-buka="p-baru"><x-ico n="tambah" />{{ __('Add seller') }}</button></div>
    <div class="mt n4 km-j">@foreach (['sales' => ['duit', __('Sales'), __('This month\'s orders')], 'commission' => ['komisen', __('Commission'), __('From those sales')], 'waiting' => ['jam', __('Waiting'), __('Not delivered or not paid yet')], 'ready' => ['ok', __('Ready to pay'), __('Up to today')]] as $k => [$i, $t, $h])<div><span><x-ico :n="$i" s="18" />{{ $t }}</span><b>{{ rm($sum[$k]) }}</b><small>{{ $k === 'sales' && ! $m->isCurrentMonth() ? __('Orders in that month') : $h }}</small></div>@endforeach</div>
    @if ($norate)<p class="nota-kos km-n"><x-ico n="amaran" s="18" /><span>{{ __('The usual rate is still 0%, so new orders give no commission.') }} <a class="ln" href="{{ route('commission.rates') }}">{{ __('Set the rate') }}</a></span></p>@endif
    @if ($any > 10)<form class="cari-baris" role="search"><input type="hidden" name="month" value="{{ $m->format('Y-m') }}"><label class="cari"><x-ico n="cari" /><span class="sr">{{ __('Search sellers') }}</span><input type="search" name="search" value="{{ $search }}" placeholder="{{ __('Name or phone') }}"></label></form>@endif
    <div class="km th" aria-hidden="true"><span>{{ __('Seller') }}</span><span>{{ __('Sales') }}</span><span>{{ __('Commission') }}</span><span>{{ __('Waiting') }}</span><span>{{ __('Ready to pay') }}</span><span></span></div>
    @forelse ($sellers as $s)
    <div @class(['km', 'tutup' => ! $s->active])><a class="nk km-o" href="{{ route('commission.show', [$s, 'month' => $m->isCurrentMonth() ? null : $m->format('Y-m')]) }}"><x-muka :u="$s->face()" s="42" /><span><strong>{{ $s->name }}</strong><small>{{ $s->active ? $s->kindName().', '.$s->rateText($team) : __('Closed') }}</small></span></a>
        <span class="km-a"><small class="lb">{{ __('Sales') }}</small><b>{{ rm($s->f->sales) }}</b><small>{{ trans_choice(':n order|:n orders', $s->f->n, ['n' => number_format($s->f->n)]) }}</small></span>
        <span class="km-a"><small class="lb">{{ __('Commission') }}</small><b>{{ rm($s->f->commission) }}</b></span>
        <span class="km-a"><small class="lb">{{ __('Waiting') }}</small><b>{{ rm($s->f->waiting) }}</b></span>
        <span @class(['km-a', 'km-r', 'ada' => $s->f->ready > 0, 'hutang-k' => $s->f->ready < 0])><small class="lb">{{ __('Ready to pay') }}</small><b>{{ rm($s->f->ready) }}</b></span>
        <span class="km-b">@if ($s->f->ready > 0)<a class="bt h" href="{{ route('commission.pay', $s) }}"><x-ico n="duit" />{{ __('Pay') }}</a>@else<a class="bt" href="{{ route('commission.show', $s) }}"><x-ico n="mata" />{{ __('View') }}</a>@endif</span></div>
    @empty<div class="kosong besar"><x-ico n="cari" s="40" /><strong>{{ __('No sellers match.') }}</strong></div>@endforelse
    {{ $sellers->links('pager') }}
    @endif
</section>
<x-panel id="p-baru" :title="__('Add seller')" wide><form method="post" action="{{ route('sellers.store') }}">@csrf<x-penjual-form :staff="$staff" :usual="$usual" login />
    <div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="silang" />{{ __('Close') }}</button><button class="bt h"><x-ico n="ok" />{{ __('Save') }}</button></div></form></x-panel>
</x-layout>
