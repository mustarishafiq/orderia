@php
    use App\Models\Order;
    $bil = \App\Support\Dashboard::counts();
    $q = array_filter(['tab' => $tab, 'hold' => $hold] + $f);
    $to = fn (array $x) => route('orders', array_filter([...$q, ...$x]));
    $aktif = count(array_filter([$f['channel'], $f['courier'], $f['pay']]));
    $gerak = ['new' => ['main', __('Process'), __('Process orders')], 'processing' => ['kotak', __('Packed'), __('Mark as packed')], 'ready' => ['lori', __('Hand over'), __('Hand to courier')], 'shipped' => ['ok', __('Delivered'), __('Mark as delivered')]][$tab] ?? null;
    $tabs = ['new' => __('New orders'), 'processing' => __('Processing'), 'ready' => __('Waiting pickup'), 'shipped' => __('Shipped'), 'hold' => __('Needs attention'), 'done' => __('Delivered'), 'returned' => __('Returned'), 'cancelled' => __('Cancelled'), 'all' => __('All orders')];
    $sub = in_array($tab, ['new', 'hold']) ? ['' => [__('Ready to process'), 'new', ['tab' => 'new', 'hold' => null]], 'address' => [__('Incomplete address'), 'address', ['tab' => 'hold', 'hold' => 'address']], 'stock' => [__('Not enough stock'), 'stock', ['tab' => 'hold', 'hold' => 'stock']], 'unpaid' => [__('Payment not confirmed'), 'unpaid', ['tab' => 'hold', 'hold' => 'unpaid']]] : null;
@endphp
<x-layout :title="__('Orders')" at="orders">
<nav class="pil" aria-label="{{ __('Order status') }}">
    @foreach ($tabs as $k => $n)<a class="p{{ $k }}" href="{{ route('orders', ['tab' => $k]) }}" @if ($tab === $k) aria-current="page" @endif>{{ $n }} <em>{{ number_format($bil[$k]) }}</em></a>@endforeach
</nav>
<section class="kd tapis">
    <form class="cari-baris" action="{{ route('orders') }}" role="search">
        @foreach (['tab' => $tab, 'hold' => $hold, 'channel' => $f['channel'], 'courier' => $f['courier'], 'pay' => $f['pay']] as $k => $v)@if ($v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif @endforeach
        <label class="cari"><x-ico n="cari" /><span class="sr">{{ __('Search orders') }}</span><input type="search" name="search" value="{{ $f['search'] }}" placeholder="{{ __('Order number, name, phone or product') }}"></label>
        <button type="button" class="bt btn-tapis" data-buka-tapis aria-expanded="false" aria-controls="tapisan"><x-ico n="tapis" /><span>{{ __('Filter') }}</span>@if ($aktif)<em>{{ $aktif }}</em>@endif</button>
        @if ($aktif || $f['search'])<a class="bt" href="{{ route('orders', array_filter(['tab' => $tab, 'hold' => $hold])) }}"><x-ico n="semula" /><span>{{ __('Reset') }}</span></a>@endif
    </form>
    <div class="tapisan" id="tapisan">
        @foreach ([[__('Channel'), 'channel', array_map(fn ($c) => $c['name'], array_filter(config('orderia.channels'), fn ($c) => $c['manual']))], [__('Courier'), 'courier', array_map(fn ($c) => __($c['name']), $couriers)], [__('Payment'), 'pay', Order::payNames()]] as [$n, $k, $opt])
        <div><span>{{ $n }}</span><div class="cip"><a href="{{ $to([$k => null]) }}" @if (! $f[$k]) aria-current="true" @endif>{{ __('All') }}</a>@foreach ($opt as $v => $t)<a href="{{ $to([$k => $v]) }}" @if ($f[$k] === $v) aria-current="true" @endif>{{ $t }}</a>@endforeach</div></div>
        @endforeach
    </div>
</section>
<form class="kd senarai" method="post" action="{{ route('orders.move') }}" data-pukal data-jumlah="{{ $orders->total() }}">@csrf
    <input type="hidden" name="from" value="{{ $tab }}"><input type="hidden" name="all" value="">
    @foreach (['tab' => $tab, 'hold' => $hold] + $f as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
    @if ($sub)
    <div class="tabs">@foreach ($sub as $k => [$n, $c, $x])<a href="{{ $to($x) }}" @class(['merah' => $k && $bil[$c]]) @if ($tab === $x['tab'] && (string) $hold === $k) aria-current="page" @endif>{{ $n }}<em>{{ number_format($bil[$c]) }}</em></a>@endforeach</div>
    @endif
    @if ($orders->isNotEmpty())
    <div class="pukal">
        <label class="tanda-semua"><input type="checkbox" data-semua aria-label="{{ __('Tick every order on this page') }}"><span class="kelabu" data-tiada>{{ __('Tick orders for bulk actions') }}</span><strong data-ada hidden></strong></label>
        @if ($orders->total() > $orders->count())<button type="button" class="ln" data-ambil hidden>{{ __('Choose all :n', ['n' => number_format($orders->total())]) }}</button>@endif
        <div class="kanan">
            @if ($gerak)<button class="bt h" data-perlu disabled><x-ico :n="$gerak[0]" /><span>{{ $gerak[2] }}</span></button>@endif
            @if (! in_array($tab, ['cancelled', 'returned', 'hold']))<button class="bt" data-perlu disabled formaction="{{ route('orders.labels') }}" formtarget="_blank"><x-ico n="cetak" /><span>{{ __('Print labels') }}</span></button>@endif
            @can('sales')<a class="bt" href="{{ route('orders.csv', $q) }}"><x-ico n="turun" /><span>{{ __('Export') }}</span></a>@endcan
        </div>
    </div>
    <div class="kepala" aria-hidden="true"><span>{{ __('Products') }}</span><span>{{ __('Value and payment') }}</span><span>{{ __('Receiver') }}</span><span>{{ __('Courier and tracking') }}</span><span>{{ __('Status') }}</span><span></span></div>
    @endif
    @forelse ($orders as $o)
    <article class="od">
        <div class="oh"><input type="checkbox" name="ids[]" value="{{ $o->id }}" aria-label="{{ __('Tick order #:n', ['n' => $o->number]) }}"><a class="ln" href="{{ route('orders.show', $o) }}">#{{ $o->number }}</a><x-tanda :c="$o->channelInfo()" /><span>{{ $o->channelInfo()['name'] }}</span><time class="kelabu" datetime="{{ $o->created_at->toIso8601String() }}">{{ bila($o->created_at) }}</time></div>
        <div class="ob">
            <div class="c0">
                @foreach ($o->items->take(3) as $i)<div class="it"><x-pic :p="$i->product" :name="$i->name" /><div><strong>{{ $i->name }}</strong><span class="kelabu">{{ $i->variant ?: $i->sku }}</span></div><b>x {{ $i->qty }}</b></div>@endforeach
                @if ($o->items->count() > 3)<a class="ln" href="{{ route('orders.show', $o) }}">{{ __('and :n more products', ['n' => $o->items->count() - 3]) }}</a>@endif
            </div>
            <div class="c1"><strong>{{ rm($o->total) }}</strong><span class="st b-{{ $o->pay === 'cod' ? 'cod' : ($o->paid_at ? 'ok' : 'low') }}">{{ $o->pay === 'cod' ? __('COD') : ($o->paid_at ? __('Paid') : __('Not paid')) }}</span></div>
            <div class="c2"><span>{{ $o->name }}</span><span class="kelabu">{{ $o->place() }}</span></div>
            <div class="c3"><span>{{ __($o->courierInfo()['name']) }}</span><span class="kelabu">{{ $o->tracking ?: __('No tracking yet') }}</span></div>
            <div class="c4"><span class="st o-{{ $o->hold ? 'hold' : $o->status }}">{{ $o->hold ? Order::holdNames()[$o->hold] : $o->statusName() }}</span>@if ($o->printed_at && $o->isOpen())<span class="kelabu">{{ __('Label printed') }}</span>@endif</div>
            <div class="c5">
                @if ($gerak)<button class="bt l" name="one" value="{{ $o->id }}"><x-ico :n="$gerak[0]" /><span>{{ $gerak[1] }}</span></button>
                @elseif ($o->hold)<a class="bt l" href="{{ route('orders.show', $o) }}"><x-ico :n="['address' => 'pin', 'stock' => 'stok', 'unpaid' => 'bank'][$o->hold]" /><span>{{ __('Fix') }}</span></a>
                @else<a class="bt" href="{{ route('orders.show', $o) }}"><x-ico n="mata" /><span>{{ __('View') }}</span></a>@endif
            </div>
        </div>
    </article>
    @empty
    <div class="kosong besar"><x-ico :n="$f['search'] || $aktif ? 'cari' : 'order'" s="40" /><strong>{{ $f['search'] || $aktif ? __('No orders match.') : __('No orders here.') }}</strong>@if ($f['search'] || $aktif)<p>{{ __('Try another word or reset the filter.') }}</p>@elseif ($tab === 'new')@can('sales')<a class="bt h" href="{{ route('orders.create') }}"><x-ico n="tambah" />{{ __('Create an order') }}</a>@endcan @endif</div>
    @endforelse
    {{ $orders->links('pager') }}
</form>
</x-layout>
