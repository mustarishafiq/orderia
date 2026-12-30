@php
    use App\Support\Report;
    $kpi = ['sales' => ['duit', __('Sales'), rm($t->sales), Report::change($t->sales, $o->sales), true], 'n' => ['order', __('Orders'), number_format($t->n), Report::change($t->n, $o->n), true], 'avg' => ['stok', __('Average order'), rm($t->avg), Report::change($t->avg, $o->avg), true]]
        + ($admin ? ['profit' => ['laporan', __('Profit'), rm($t->profit), Report::change($t->profit, $o->profit), true]] : ['refund' => ['pulang', __('Refunded'), rm($t->refund), Report::change($t->refund, $o->refund), false]]);
    $n0 = $dates->count(); $step = (int) ceil($n0 / 7);
    $label = fn ($d) => $rep->byMonth() ? $d->copy()->locale(app()->getLocale())->translatedFormat('M Y') : tarikh($d);
    $max = max(1, $channels->max('sales') ?? 1);
    $lines = [[__('Products sold'), $t->goods], [__('Postage charged'), $t->postage], [__('Discounts'), -$t->discount], [__('Refunded'), -$t->refund]];
@endphp
<x-layout :title="__('Reports')" at="reports">
<section class="kd jadual-kd" data-graf>
    @include('reports.atas')
    <div class="mt n4">@foreach ($kpi as $k => [$i, $n, $v, $u, $good])<button type="button" data-pilih-graf="{{ $k }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}"><span><x-ico :n="$i" s="18" />{{ $n }}</span><b>{{ Str::before($v, '.') }}@if (str_contains($v, '.'))<s>.{{ Str::after($v, '.') }}</s>@endif</b><small>@if ($u === null){{ __('Nothing to compare yet') }}@else<strong @class(['naik' => $good ? $u >= 0 : $u <= 0, 'turun' => $good ? $u < 0 : $u > 0])>{{ $u > 0 ? '+' : '' }}{{ number_format($u) }}%</strong>@endif</small></button>@endforeach</div>
    @if ($t->n || $t->cost)
    @foreach ($kpi as $k => [, $name])
    @php
        // Hari yang rugi turun ke bawah garis sifar, jadi garis grid dikira daripada kedua-dua belah.
        $div = $k === 'n' ? 1 : 100;
        $grid = paksi(max($dates->max($k), -$dates->min($k)) / $div) / 4;
        $up = max(1, (int) ceil($dates->max($k) / $div / $grid)); $down = (int) ceil(max(0, -$dates->min($k)) / $div / $grid); $all = $up + $down;
    @endphp
    <div class="graf graf-l" data-graf-isi="{{ $k }}" @unless ($loop->first) hidden @endunless role="img" aria-label="{{ __(':x in each period. The By date tab has the figures.', ['x' => $name]) }}">
        <div class="gy">@for ($y = $up; $y >= -$down; $y--)<span>{{ $k === 'n' ? '' : ($y < 0 ? '-RM' : 'RM') }}{{ number_format(abs($grid * $y)) }}</span>@endfor</div>
        <div class="gk"><svg viewBox="0 0 1000 200" preserveAspectRatio="none">@for ($y = 0; $y <= $all; $y++)<path @class(['grid', 'sifar' => $y === $up]) d="M0 {{ round($y / $all * 200, 2) }}H1000"/>@endfor</svg>
            <div class="tiang">@foreach ($dates as $i => $d)@php $h = round(abs($d->$k) / $div / $grid / $all * 100, 2); @endphp<span tabindex="-1"><i @class(['rugi' => $d->$k < 0]) style="height: {{ $h }}%; bottom: {{ round($down / $all * 100 - ($d->$k < 0 ? $h : 0), 2) }}%"></i><em @class(['kanan' => $i >= $n0 / 2])><b>{{ $label($d->date) }}</b>@foreach ($kpi as $x => [, $nx])<span @class(['ini' => $x === $k])>{{ $nx }} {{ $x === 'n' ? number_format($d->n) : rm($d->$x) }}</span>@endforeach</em>@if ($i % $step === 0)<small @class(['genap' => $i / $step % 2])>{{ $label($d->date) }}</small>@endif</span>@endforeach</div></div>
        <div class="gx2"></div>
    </div>
    @endforeach
    @endif
    <p class="kelabu banding">{{ __('Compared with the :n days before, :a to :b.', ['n' => $rep->days(), 'a' => tarikh($old->from), 'b' => tarikh($a->copy()->subDay())]) }}</p>
    @if ($lama->n)<a class="ol-l" href="{{ route('past') }}"><i class="ikon-g w-kl"><x-ico n="sejarah" s="20" /></i><span><strong>{{ __('Your old system sold :rm in these dates', ['rm' => rm((int) $lama->rm)]) }}</strong><small>{{ trans_choice(':n old order, not counted above|:n old orders, not counted above', $lama->n, ['n' => number_format($lama->n)]) }}</small></span><x-ico n="kanan" s="16" /></a>@endif
</section>
@if (! $t->n && ! $t->cost)
<section class="kd"><div class="kosong besar"><x-ico n="laporan" s="40" /><strong>{{ __('No orders in this period.') }}</strong><p>{{ __('Choose other dates to see sales.') }}</p></div></section>
@else
<div class="g3">
    <section class="kd">
        <h2>{{ $admin ? __('From sales to profit') : __('How sales add up') }}</h2>
        <dl class="kira-u">
            @foreach ($lines as [$k, $v])<div><dt>{{ $k }}</dt><dd>{{ rm($v) }}</dd></div>@endforeach
            <div class="jumlah"><dt>{{ __('Sales') }}</dt><dd>{{ rm($t->sales) }}</dd></div>
            @if ($admin)
            <div><dt>{{ __('Paid to couriers') }}</dt><dd>{{ rm(-$t->courier) }}</dd></div>
            <div><dt>{{ __('Product cost') }}</dt><dd>{{ rm(-$t->cost) }}</dd></div>
            <div><dt>{{ __('COD and marketplace fees') }}</dt><dd>{{ rm(-$t->fee) }}</dd></div>
            @if ($t->commission)<div><dt>{{ __('Sellers\' commission') }}</dt><dd>{{ rm(-$t->commission) }}</dd></div>@endif
            <div class="jumlah untung"><dt>{{ __('Profit') }}@if ($t->margin !== null)<small>{{ __(':n% of sales', ['n' => $t->margin]) }}</small>@endif</dt><dd>{{ rm($t->profit) }}</dd></div>
            @endif
        </dl>
        @if ($nocost)<a class="nota-kos" href="{{ route('products') }}"><x-ico n="amaran" s="18" /><span>{{ __(':n products sold have no cost price, so the real profit is lower.', ['n' => number_format($nocost)]) }}</span></a>@endif
        <p class="kelabu">{{ $admin ? __('Before ads, salaries and other business costs. Refunds count on the day the order was placed.') : __('Refunds count on the day the order was placed.') }}</p>
    </section>
    <section class="kd"><h2>{{ __('Sales by channel') }}</h2>
        <div class="baris">@forelse ($channels as $c)
            <div class="sal"><x-tanda :c="(array) $c" s="38" /><div><div class="du"><strong>{{ $c->name }}</strong><strong>{{ rm($c->sales) }}</strong></div><div class="bar"><i style="width: {{ max(0, $c->sales / $max * 100) }}%; background: {{ $c->color }}"></i></div><div class="du kelabu"><span>{{ trans_choice(':n order|:n orders', (int) $c->n, ['n' => number_format($c->n)]) }}</span>@if ($admin)<span>{{ __('Profit :rm', ['rm' => rm($c->profit)]) }}</span>@endif</div></div></div>
            @empty<p class="kosong"><x-ico n="order" s="30" />{{ __('No orders in this period.') }}</p>@endforelse</div></section>
    <section class="kd"><div class="kh"><h2>{{ __('Best sellers') }}</h2><a class="ln" href="{{ route('reports', $period + ['tab' => 'products']) }}">{{ __('All products') }}<x-ico n="kanan" s="16" /></a></div>
        <div class="baris">@forelse ($best as $x)
            <div class="pr"><x-pic :p="$photos[$x->id]" s="48" /><div><strong>{{ $photos[$x->id]->name }}</strong><span class="kelabu">{{ $photos[$x->id]->variant ? $photos[$x->id]->variant.', ' : '' }}{{ trans_choice(':n unit|:n units', (int) $x->units, ['n' => number_format($x->units)]) }}</span></div><strong>{{ rm($x->sales) }}</strong></div>
            @empty<p class="kosong"><x-ico n="kotak" s="30" />{{ __('No orders in this period.') }}</p>@endforelse</div></section>
</div>
@endif
@include('reports.tarikh')
</x-layout>
