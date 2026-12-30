@php
    $s = $today['sum']; $h = $today['hour'];
    $bil = \App\Support\Dashboard::counts();
    $tiles = [['new', 'order', 'a', __('New orders'), ['tab' => 'new']], ['processing', 'kotak', 'b', __('Processing'), ['tab' => 'processing']], ['ready', 'lori', 'c', __('Waiting pickup'), ['tab' => 'ready']],
        ['address', 'pin', 'e', __('Incomplete address'), ['tab' => 'hold', 'hold' => 'address']], ['stock', 'stok', 'e', __('Not enough stock'), ['tab' => 'hold', 'hold' => 'stock']], ['unpaid', 'bank', 'e', __('Payment not confirmed'), ['tab' => 'hold', 'hold' => 'unpaid']]];
    foreach ([['link', 'sambung', __('Product not matched')], ['cancel', 'silang', __('Buyer wants to cancel')]] as [$k, $i, $n]) {
        $bil[$k] && $tiles[] = [$k, $i, 'e', $n, ['tab' => 'hold', 'hold' => $k]];
    }
    // Dua set graf, order dan jualan. Butang menukar yang mana satu nampak.
    $draw = function (string $k) use ($today, $h) {
        $a = array_column($today['hours'], $k); $b = array_column($today['before'], $k);
        $max = max(1, max($a), max($b)); $div = $k === 'rm' ? 100 : 1; $v = $max / $div;
        $top = paksi($v);
        $pt = fn ($i, $n) => round($i / 23 * 1000, 1).','.round(200 - $n / $div / $top * 200, 1);
        $line = fn ($r, $to) => implode(' ', array_map(fn ($i) => $pt($i, $r[$i]), range(0, $to)));
        // Jam sekarang belum habis, jadi hujungnya putus-putus supaya tak nampak macam jualan jatuh.
        return ['a' => $line($a, max(0, $h - 1)), 'c' => $h ? $pt($h - 1, $a[$h - 1]).' '.$pt($h, $a[$h]) : '', 'b' => $line($b, 23), 'fill' => '0,200 '.$line($a, max(0, $h - 1)).' '.round(max(0, $h - 1) / 23 * 1000, 1).',200', 'x' => $h / 23 * 100, 'y' => 100 - $a[$h] / $div / $top * 100,
            'ticks' => array_map(fn ($f) => number_format($top * $f), [1, .75, .5, .25, 0]), 'av' => $a, 'bv' => $b];
    };
    $g = ['n' => $draw('n'), 'rm' => $draw('rm')];
@endphp
<x-layout :title="__('Dashboard')" at="home">
@if ($panduan)<x-panduan :g="$panduan" :penuh="$all" />@elseif (! $hasProduct)
<section class="kd mula"><img src="{{ asset('img/logo-tanda.svg') }}" alt="" width="64" height="64"><div><h2>{{ __('Welcome to Orderia') }}</h2><p>@can('admin'){{ __('Start by adding the products you sell. After that you can create your first order.') }}@else{{ __('Your shop admin is still setting things up. Orders show up here once they come in.') }}@endcan</p></div>@can('admin')<a class="bt h" href="{{ route('products') }}#p-baru"><x-ico n="tambah" />{{ __('Add product') }}</a>@endcan</section>
@endif
<section class="kd">
    <h2>{{ __('To do') }}</h2>
    <div class="tugas">
        @foreach ($tiles as [$k, $i, $w, $n, $q])
        <a class="t{{ $bil[$k] || $w !== 'e' ? $w : 'f' }}" href="{{ route('orders', $q) }}"><i><x-ico :n="$i" s="21" /></i><b>{{ number_format($bil[$k]) }}</b><span>{{ $n }}</span></a>
        @endforeach
    </div>
</section>
<div class="g2">
    <section class="kd" data-graf>
        <div class="kh"><h2>{{ __('Sales today') }}</h2><span class="kelabu">{{ __(':d, until :t', ['d' => tarikh(now()), 't' => now()->format('H:i')]) }}</span></div>
        <div class="mt">
            @foreach ([['n', __('Orders'), number_format($s['n']), 'order'], ['rm', __('Sales'), rm($s['rm']), 'duit'], ['avg', __('Average order'), rm($s['avg']), 'stok']] as [$k, $n, $v, $i])
            <{{ $k === 'avg' ? 'div' : 'button type=button' }} class="m-{{ $k }}" @if ($k !== 'avg') data-pilih-graf="{{ $k }}" aria-pressed="{{ $k === 'n' ? 'true' : 'false' }}" @endif><span><x-ico :n="$i" s="18" />{{ $n }}</span><b>{{ $v }}</b><small>@if (($u = $today['up'][$k]) === null){{ __('No orders at this time yesterday') }}@else<strong @class(['naik' => $u >= 0, 'turun' => $u < 0])>{{ $u >= 0 ? '+' : '' }}{{ $u }}%</strong> {{ __('from yesterday') }}@endif</small></{{ $k === 'avg' ? 'div' : 'button' }}>
            @endforeach
        </div>
        <div class="petunjuk"><span><i class="p1"></i>{{ __('Today') }}</span><span><i class="p2"></i>{{ __('Yesterday') }}</span></div>
        @foreach ($g as $k => $x)
        <div class="graf" data-graf-isi="{{ $k }}" @if ($k !== 'n') hidden @endif role="img" aria-label="{{ $k === 'n' ? __('Orders per hour, today against yesterday') : __('Sales per hour in RM, today against yesterday') }}">
            <div class="gy">@foreach ($x['ticks'] as $t)<span>{{ $t }}</span>@endforeach</div>
            <div class="gk">
                <svg viewBox="0 0 1000 200" preserveAspectRatio="none"><defs><linearGradient id="g{{ $k }}" x2="0" y2="1"><stop stop-color="#0d9486" stop-opacity=".34"/><stop offset="1" stop-color="#0d9486" stop-opacity=".02"/></linearGradient></defs>
                    @foreach ([0, 50, 100, 150, 200] as $y)<path class="grid" d="M0 {{ $y }}H1000"/>@endforeach
                    <polygon points="{{ $x['fill'] }}" fill="url(#g{{ $k }})"/><polyline class="lb" points="{{ $x['b'] }}"/><polyline class="la" points="{{ $x['a'] }}"/><polyline class="la lc" points="{{ $x['c'] }}"/></svg>
                <i class="titik" style="left: {{ $x['x'] }}%; top: {{ $x['y'] }}%"></i>
                <div class="hv">@for ($i = 0; $i < 24; $i++)<span tabindex="-1"><em @class(['kanan' => $i > 15])><b>{{ sprintf('%02d:00', $i) }}</b>@if ($i <= $h)<span>{{ __('Today') }} {{ $k === 'rm' ? rm($x['av'][$i]) : $x['av'][$i] }}</span>@endif<span>{{ __('Yesterday') }} {{ $k === 'rm' ? rm($x['bv'][$i]) : $x['bv'][$i] }}</span></em></span>@endfor</div>
            </div>
            <div class="gx"><span>00:00</span><span>06:00</span><span>12:00</span><span>18:00</span><span>23:00</span></div>
        </div>
        @endforeach
    </section>
    <section class="kd">
        <h2>{{ __('Sales by channel') }}</h2>
        @if ($today['channels']->isEmpty())
        <p class="kosong"><x-ico n="order" s="30" />{{ __('No orders yet today.') }}</p>
        @else
        <div class="susun" aria-hidden="true">@foreach ($today['channels'] as $c)<i style="flex: {{ max(1, $c['rm']) }}; background: {{ $c['color'] }}"></i>@endforeach</div>
        <div class="baris">
            @foreach ($today['channels'] as $c)
            <a class="sal" href="{{ route('orders', ['tab' => 'all', 'channel' => $c['key']]) }}"><x-tanda :c="$c" s="36" /><div><div class="du"><strong>{{ $c['name'] }}</strong><strong>{{ rm($c['rm']) }}</strong></div><div class="bar"><i style="width: {{ $c['pct'] }}%; background: {{ $c['color'] }}"></i></div><div class="du kelabu"><span>{{ trans_choice(':n order|:n orders', (int) $c['n'], ['n' => number_format($c['n'])]) }}</span><span>{{ $c['pct'] }}%</span></div></div></a>
            @endforeach
        </div>
        @endif
    </section>
</div>
<div class="g3">
    <section class="kd">
        <div class="kh"><h2>{{ __('Best sellers') }}</h2><span class="kelabu">{{ __('Last 7 days') }}</span></div>
        <div class="baris">
            @forelse ($best as $p)
            <div class="pr"><x-pic :p="$p" s="48" /><div><strong>{{ $p->name }}</strong><span class="kelabu">{{ $p->variant ? $p->variant.', ' : '' }}{{ trans_choice(':n unit|:n units', (int) $p->qty, ['n' => number_format($p->qty)]) }}</span></div><strong>{{ rm($p->rm) }}</strong></div>
            @empty
            <p class="kosong"><x-ico n="kotak" s="30" />{{ __('No sales in the last 7 days.') }}</p>
            @endforelse
        </div>
    </section>
    <section class="kd">
        <h2>{{ __('Parcels by courier') }}</h2>
        <div class="baris">
            @forelse ($pickup as $c)
            <a class="sal" href="{{ route('orders', ['tab' => 'ready', 'courier' => $c['key']]) }}"><x-tanda :c="$c" s="38" /><div><div class="du"><strong>{{ __($c['name']) }}</strong><span>{{ __(':a of :b packed', ['a' => number_format($c['ready']), 'b' => number_format($c['n'])]) }}</span></div><div class="bar"><i style="width: {{ $c['n'] ? $c['ready'] / $c['n'] * 100 : 0 }}%; background: {{ $c['color'] }}"></i></div></div></a>
            @empty
            <p class="kosong"><x-ico n="lori" s="30" />{{ __('No parcels to send.') }}</p>
            @endforelse
        </div>
    </section>
    <div class="gl">
    @can('sales')
    <section class="kd kod">
        <div class="kh"><h2>{{ __('COD money') }}</h2><a class="ln" href="{{ route('cod') }}">{{ __('View') }}<x-ico n="kanan" s="16" /></a></div>
        <strong class="besar-n">{{ rm($cod->sum('rm')) }}</strong>
        <p class="kelabu">{{ __('Couriers still owe this for :n delivered orders.', ['n' => number_format($cod->sum('n'))]) }}</p>
        @if ($late = $cod->sum('late'))<a class="st s-out" href="{{ route('cod') }}">{{ __(':n orders late by more than :d days', ['n' => number_format($late), 'd' => config('orderia.cod_days')]) }}</a>@endif
    </section>
    @endcan
    <section class="kd">
        <div class="kh"><h2>{{ __('Stock to top up') }}</h2><a class="ln" href="{{ route('stock') }}">{{ __('View stock') }}<x-ico n="kanan" s="16" /></a></div>
        <div class="baris">
            @forelse ($low as $p)
            <a class="pr" href="{{ route('stock', ['search' => $p->sku]) }}"><x-pic :p="$p" s="48" /><div><strong>{{ $p->name }}</strong><span class="kelabu">{{ __(':a left, minimum :b', ['a' => number_format($p->free()), 'b' => number_format($p->low_at)]) }}</span><div class="bar"><i class="b-{{ $p->level() }}" style="width: {{ $p->low_at ? max(3, min(100, $p->free() / $p->low_at * 100)) : 3 }}%"></i></div></div><span class="st s-{{ $p->level() }}">{{ $p->levelName() }}</span></a>
            @empty
            <p class="kosong"><x-ico n="ok" s="30" />{{ __('All products have enough stock.') }}</p>
            @endforelse
        </div>
    </section>
    </div>
</div>
</x-layout>
