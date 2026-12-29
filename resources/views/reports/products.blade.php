@php $cols = [['units', __('Sold')], ['back', __('Returned')], ['sales', __('Sales')], ...($admin ? [['profit', __('Profit')]] : [])]; @endphp
<x-layout :title="__('Reports')" at="reports">
<section class="kd jadual-kd">
    @include('reports.atas')
    @if ($rows->isNotEmpty())
    <div @class(['tb th tb-l', 'tiada-u' => ! $admin])><span>{{ __('Product') }}</span>@foreach ($cols as [$k, $n])<a href="{{ route('reports', $period + ['tab' => 'products', 'sort' => $k]) }}" @if ($sort === $k) aria-current="true" @endif>{{ $n }}@if ($sort === $k)<x-ico n="bawah" s="14" />@endif</a>@endforeach</div>
    <form class="susunan" action="{{ route('reports') }}">@foreach ($period + ['tab' => 'products'] as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach<select name="sort" data-hantar aria-label="{{ __('Sort by') }}">@foreach ($cols as [$k, $n])<option value="{{ $k }}" @selected($sort === $k)>{{ Str::ucfirst(__('Highest :n first', ['n' => mb_strtolower($n)])) }}</option>@endforeach</select></form>
    @endif
    @forelse ($rows as $x)
    <div @class(['tb tb-l', 'tiada-u' => ! $admin])><div class="nm"><x-pic :p="$photos[$x->id]" s="44" /><div><strong>{{ $photos[$x->id]->name }}</strong><span class="kelabu">{{ $photos[$x->id]->variant ? $photos[$x->id]->variant.', ' : '' }}{{ $photos[$x->id]->sku }}</span></div></div>
        <span class="l1"><small>{{ __('Sold') }} </small>{{ number_format($x->units) }}</span><span @class(['l2', 'tiada' => ! $x->back])><small>{{ __('Returned') }} </small>{{ number_format($x->back) }}</span><strong class="l3">{{ rm($x->sales) }}</strong>@if ($admin)<span class="l4"><b @class(['turun' => $x->profit < 0])><small>{{ __('Profit') }} </small>{{ rm($x->profit) }}</b>@if ($x->margin !== null)<em class="kelabu">{{ $x->margin }}%</em>@endif</span>@endif</div>
    @empty<div class="kosong besar"><x-ico n="kotak" s="40" /><strong>{{ __('No orders in this period.') }}</strong></div>@endforelse
    @if ($rows->isNotEmpty())<p class="lagi kelabu">{{ $admin ? __('Sales are after discounts and refunds, without postage. COD and marketplace fees are not split by product.') : __('Sales are after discounts and refunds, without postage.') }}</p>@endif
    {{ $rows->links('pager') }}
</section>
@include('reports.tarikh')
</x-layout>
