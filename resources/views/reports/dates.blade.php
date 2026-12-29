@php $m = $rep->byMonth(); @endphp
<x-layout :title="__('Reports')" at="reports">
<section class="kd jadual-kd">
    @include('reports.atas')
    <div @class(['tb th tb-l tb-d', 'tiada-u' => ! $admin]) aria-hidden="true"><span>{{ $m ? __('Month') : __('Date') }}</span><span>{{ __('Orders') }}</span><span>{{ __('Refunded') }}</span><span>{{ __('Sales') }}</span>@if ($admin)<span>{{ __('Profit') }}</span>@endif</div>
    @foreach ([null, ...$rows] as $x)
    @php $d = $x; $x ??= $t; @endphp
    <div @class(['tb tb-l tb-d', 'tiada-u' => ! $admin, 'semua' => ! $d, 'sepi' => $d && ! $x->n && ! $x->profit])><strong class="nm">{{ ! $d ? __('Total') : ($m ? $d->date->copy()->locale(app()->getLocale())->translatedFormat('F Y') : $d->date->copy()->locale(app()->getLocale())->translatedFormat($d->date->isCurrentYear() ? 'D, j M' : 'D, j M Y')) }}</strong>
        <span class="l1"><small>{{ __('Orders') }} </small>{{ number_format($x->n) }}</span><span @class(['l2', 'tiada' => ! $x->refund])><small>{{ __('Refunded') }} </small>{{ rm($x->refund) }}</span><strong class="l3">{{ rm($x->sales) }}</strong>@if ($admin)<span class="l4"><b @class(['turun' => $x->profit < 0])><small>{{ __('Profit') }} </small>{{ rm($x->profit) }}</b>@if ($x->margin !== null)<em class="kelabu">{{ $x->margin }}%</em>@endif</span>@endif</div>
    @endforeach
</section>
@include('reports.tarikh')
</x-layout>
