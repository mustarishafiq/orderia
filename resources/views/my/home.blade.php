<x-layout :title="$team->name" at="home">
@if ($fix)<section class="kd perlu"><i><x-ico n="pin" s="22" /></i><div><strong>{{ trans_choice(':n order has an incomplete address|:n orders have an incomplete address', $fix, ['n' => number_format($fix)]) }}</strong><p>{{ __('The shop cannot send it until the address is complete.') }}</p></div><a class="bt h" href="{{ route('my.orders', ['tab' => 'fix']) }}"><x-ico n="pin" />{{ __('Complete address') }}</a></section>@endif
<section class="kd jadual-kd">
    <div class="kh"><h2>{{ __('Your sales this month') }}</h2><span class="kelabu">{{ now()->translatedFormat('F Y') }}</span></div>
    <div class="mt n4 km-j">@foreach ([['order', __('Orders'), number_format($f->n), __('Entered this month')], ['duit', __('Sales'), rm($f->sales), __('From those orders')], ['komisen', __('Commission'), rm($f->commission), $s->rateText($team)], ['ok', $f->ready < 0 ? __('To be taken back') : __('Ready to pay'), rm(abs($f->ready)), __('Waiting: :rm', ['rm' => rm($f->waiting)])]] as [$i, $t, $v, $h])<div><span><x-ico :n="$i" s="18" />{{ $t }}</span><b>{{ $v }}</b><small>{{ $h }}</small></div>@endforeach</div>
</section>
<div class="g2">
    <section class="kd jadual-kd odj-k"><div class="kh"><h2>{{ __('Latest orders') }}</h2>@if ($orders->isNotEmpty())<a class="ln" href="{{ route('my.orders') }}">{{ __('View all') }}<x-ico n="kanan" s="16" /></a>@endif</div>
        @if ($orders->isEmpty())<div class="kosong besar"><x-ico n="order" s="40" /><strong>{{ __('No orders yet.') }}</strong><p>{{ __('Enter your first order and the shop will pack and send it.') }}</p><a class="bt h" href="{{ route('my.create') }}"><x-ico n="tambah" />{{ __('New order') }}</a></div>
        @else @include('my.baris')@endif
    </section>
    <div class="gl">
        @if ($orders->isNotEmpty())<section class="kd"><h2>{{ __('Order status') }}</h2>
            <div class="st-b">@foreach ([['open', 'kotak', 'w-ku', __('In progress')], ['done', 'ok', 'w-hi', __('Delivered')], ['off', 'silang', 'w-me', __('Cancelled')]] as [$k, $i, $w, $t])<a href="{{ route('my.orders', ['tab' => $k]) }}"><i class="ikon-g {{ $w }}"><x-ico :n="$i" s="21" /></i><strong>{{ $t }}</strong><b>{{ number_format($n[$k]) }}</b><x-ico n="kanan" s="16" /></a>@endforeach</div></section>@endif
        <section class="kd"><div class="kh"><h2>{{ __('Commission payments') }}</h2><a class="ln" href="{{ route('commission') }}">{{ __('View') }}<x-ico n="kanan" s="16" /></a></div>
            <div class="baris">@forelse ($payouts as $p)<a class="km-p" href="{{ route('commission.payment', $p) }}"><i class="ikon-g"><x-ico n="duit" s="20" /></i><span><strong>{{ tarikh($p->paid_on) }}</strong><small>{{ trans_choice(':n order|:n orders', $p->orders, ['n' => number_format($p->orders)]) }}</small></span><b>{{ rm($p->total()) }}</b><x-ico n="kanan" s="16" /></a>@empty<p class="kelabu">{{ __('No commission paid yet.') }}</p>@endforelse</div></section>
        @if ($team->phone)<section class="kd"><h2>{{ __('Need help?') }}</h2><div class="nk gd-o"><i class="ikon-g"><x-ico n="kedai" s="21" /></i><div><strong>{{ $team->name }}</strong><span class="kelabu tel">{{ nomborTelefon($team->phone) }}</span></div><a class="bt kotak" href="https://wa.me/{{ $team->phone }}" target="_blank" rel="noopener" title="WhatsApp"><x-ico n="wa" /><span class="sr">WhatsApp</span></a></div></section>@endif
    </div>
</div>
</x-layout>
