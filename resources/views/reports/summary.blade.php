@php
    use App\Support\Report;
    $kpi = [[__('Sales'), rm($t->sales), Report::change($t->sales, $o->sales), true], [__('Orders'), number_format($t->n), Report::change($t->n, $o->n), true], [__('Average order'), rm($t->avg), Report::change($t->avg, $o->avg), true],
        $admin ? [__('Profit'), rm($t->profit), Report::change($t->profit, $o->profit), true] : [__('Refunded'), rm($t->refund), Report::change($t->refund, $o->refund), false]];
    $n = $dates->count(); $step = (int) ceil($n / 6);
    $label = fn ($d) => $rep->byMonth() ? $d->copy()->locale(app()->getLocale())->translatedFormat('M Y') : tarikh($d);
    $max = max(1, $channels->max('sales') ?? 1);
    $lines = [[__('Products sold'), $t->goods], [__('Postage charged'), $t->postage], [__('Discounts'), -$t->discount], [__('Refunded'), -$t->refund]];
@endphp
<x-layout :title="__('Reports')" at="reports">
<section class="kd jadual-kd">
    @include('reports.atas')
    <dl class="kpi">@foreach ($kpi as [$k, $v, $u, $good])<div><dt>{{ $k }}</dt><dd>{{ $v }}</dd><dd class="beza2">@if ($u === null)<span>{{ __('Nothing to compare yet') }}</span>@else<strong @class(['naik' => $good ? $u >= 0 : $u <= 0, 'turun' => $good ? $u < 0 : $u > 0])>{{ $u > 0 ? '+' : '' }}{{ number_format($u) }}%</strong>@endif</dd></div>@endforeach</dl>
    <p class="kelabu banding">{{ __('Compared with the :n days before, :a to :b.', ['n' => $rep->days(), 'a' => tarikh($old->from), 'b' => tarikh($a->copy()->subDay())]) }}</p>
</section>
@if (! $t->n && ! $t->cost)
<section class="kd"><div class="kosong besar"><x-ico n="laporan" s="40" /><strong>{{ __('No orders in this period.') }}</strong><p>{{ __('Choose other dates to see sales.') }}</p></div></section>
@else
<div class="g2">
    <section class="kd" data-graf>
        <div class="kh"><h2>{{ $rep->byMonth() ? __('By month') : __('By day') }}</h2><div class="togol">@foreach (['rm' => [__('Sales'), 'duit'], 'n' => [__('Orders'), 'order']] as $k => [$x, $i])<button type="button" data-pilih-graf="{{ $k }}" aria-pressed="{{ $k === 'rm' ? 'true' : 'false' }}"><x-ico :n="$i" s="17" />{{ $x }}</button>@endforeach</div></div>
        @foreach (['rm' => 'sales', 'n' => 'n'] as $k => $f)
        @php $top = paksi($dates->max($f) / ($k === 'rm' ? 100 : 1)); @endphp
        <div class="graf" data-graf-{{ $k }} @if ($k === 'n') hidden @endif role="img" aria-label="{{ $k === 'n' ? __('Orders in each period. The By date tab has the figures.') : __('Sales in each period. The By date tab has the figures.') }}">
            <div class="gy">@foreach ([1, .75, .5, .25, 0] as $y)<span>{{ number_format($top * $y) }}</span>@endforeach</div>
            <div class="gk"><svg viewBox="0 0 1000 200" preserveAspectRatio="none">@foreach ([0, 50, 100, 150, 200] as $y)<path class="grid" d="M0 {{ $y }}H1000"/>@endforeach</svg>
                <div class="tiang">@foreach ($dates as $i => $d)<span tabindex="-1"><i style="height: {{ max(0, round($d->$f / ($k === 'rm' ? 100 : 1) / $top * 100, 2)) }}%"></i><em @class(['kanan' => $i >= $n / 2])><b>{{ $label($d->date) }}</b><span>{{ rm($d->sales) }}</span><span>{{ __(':n orders', ['n' => number_format($d->n)]) }}</span></em>@if ($i % $step === 0)<small>{{ $label($d->date) }}</small>@endif</span>@endforeach</div></div>
            <div class="gx2"></div>
        </div>
        @endforeach
    </section>
    <section class="kd">
        <h2>{{ $admin ? __('From sales to profit') : __('How sales add up') }}</h2>
        <dl class="kiraan">
            @foreach ($lines as [$k, $v])<div><dt>{{ $k }}</dt><dd>{{ rm($v) }}</dd></div>@endforeach
            <div class="jumlah"><dt>{{ __('Sales') }}</dt><dd>{{ rm($t->sales) }}</dd></div>
            @if ($admin)
            <div><dt>{{ __('Postage for couriers') }}</dt><dd>{{ rm(-$t->postage) }}</dd></div>
            <div><dt>{{ __('Product cost') }}</dt><dd>{{ rm(-$t->cost) }}</dd></div>
            <div><dt>{{ __('COD fees') }}</dt><dd>{{ rm(-$t->fee) }}</dd></div>
            <div class="jumlah untung"><dt>{{ __('Profit') }}@if ($t->margin !== null)<small>{{ __(':n% of sales', ['n' => $t->margin]) }}</small>@endif</dt><dd>{{ rm($t->profit) }}</dd></div>
            @endif
        </dl>
        @if ($nocost)<a class="nota-kos" href="{{ route('products') }}"><x-ico n="amaran" s="18" /><span>{{ __(':n products sold have no cost price, so the real profit is lower.', ['n' => number_format($nocost)]) }}</span></a>@endif
        <p class="kelabu">{{ $admin ? __('Before ads, salaries and other business costs. Refunds count on the day the order was placed.') : __('Refunds count on the day the order was placed.') }}</p>
    </section>
</div>
<div class="g2 sama">
    <section class="kd"><h2>{{ __('Sales by channel') }}</h2>
        <div class="baris">@forelse ($channels as $c)
            <div class="sal"><x-tanda :c="(array) $c" s="38" /><div><div class="du"><strong>{{ $c->name }}</strong><strong>{{ rm($c->sales) }}</strong></div><div class="bar"><i style="width: {{ max(0, $c->sales / $max * 100) }}%; background: {{ $c->color }}"></i></div><div class="du kelabu"><span>{{ __(':n orders', ['n' => number_format($c->n)]) }}</span>@if ($admin)<span>{{ __('Profit :rm', ['rm' => rm($c->profit)]) }}</span>@endif</div></div></div>
            @empty<p class="kosong"><x-ico n="order" s="30" />{{ __('No orders in this period.') }}</p>@endforelse</div></section>
    <section class="kd"><div class="kh"><h2>{{ __('Best sellers') }}</h2><a class="ln" href="{{ route('reports', $period + ['tab' => 'products']) }}">{{ __('All products') }}<x-ico n="kanan" s="16" /></a></div>
        <div class="baris">@forelse ($best as $x)
            <div class="pr"><x-pic :p="$photos[$x->id]" s="48" /><div><strong>{{ $photos[$x->id]->name }}</strong><span class="kelabu">{{ $photos[$x->id]->variant ? $photos[$x->id]->variant.', ' : '' }}{{ __(':n units', ['n' => number_format($x->units)]) }}</span></div><strong>{{ rm($x->sales) }}</strong></div>
            @empty<p class="kosong"><x-ico n="kotak" s="30" />{{ __('No orders in this period.') }}</p>@endforelse</div></section>
</div>
@endif
@include('reports.tarikh')
</x-layout>
