@php
    use App\Models\Order;
    $bil = \App\Support\Dashboard::counts();
    $q = array_filter(['tab' => $tab, 'hold' => $hold] + $f);
    $to = fn (array $x) => route('orders', array_filter([...$q, ...$x]));
    $aktif = count(array_filter([$f['channel'], $f['courier'], $f['pay'], $f['ship'], $f['warehouse'], $f['seller']]));
    $tempah = $linked && Gate::check('stock') && in_array($tab, ['new', 'processing', 'ready']);
    $atur = array_diff($market, ['shopify']) && Gate::check('stock') && in_array($tab, ['new', 'processing', 'ready']);
    $gerak = ['new' => ['main', __('Process'), __('Process orders')], 'processing' => ['kotak', __('Packed'), __('Mark as packed')], 'ready' => ['lori', __('Hand over'), __('Hand to courier')], 'shipped' => ['ok', __('Delivered'), __('Mark as delivered')]][$tab] ?? null;
    $tabs = ['new' => __('New orders'), 'processing' => __('Processing'), 'ready' => __('Waiting pickup'), 'shipped' => __('Shipped'), 'hold' => __('Needs attention'), 'done' => __('Delivered'), 'returned' => __('Returned'), 'cancelled' => __('Cancelled'), 'all' => __('All')];
    $sub = $tab === 'hold' ? ['' => [__('All'), 'hold', ['hold' => null]], 'address' => [__('Incomplete address'), 'address', ['hold' => 'address']], 'stock' => [__('Not enough stock'), 'stock', ['hold' => 'stock']], 'unpaid' => [__('Payment not confirmed'), 'unpaid', ['hold' => 'unpaid']]] + ($market || $bil['link'] || $bil['cancel'] ? ['link' => [__('Product not matched'), 'link', ['hold' => 'link']], 'cancel' => [__('Buyer wants to cancel'), 'cancel', ['hold' => 'cancel']]] : []) + (in_array('shopify', $market, true) || $bil['store'] ? ['store' => [__('Does not match Shopify'), 'store', ['hold' => 'store']]] : []) : null;
@endphp
<x-layout :title="__('Orders')" at="orders">
<section class="kd senarai" data-senarai>
<nav class="tabs" aria-label="{{ __('Order status') }}">
    @foreach ($tabs as $k => $n)<a @class(['merah' => $k === 'hold' && $bil[$k]]) href="{{ route('orders', ['tab' => $k]) }}" @if ($tab === $k) aria-current="page" @endif>{{ $n }}<em>{{ number_format($bil[$k]) }}</em></a>@endforeach
</nav>
<form class="cari-baris tapis" action="{{ route('orders') }}" role="search">
    @foreach (['tab' => $tab, 'hold' => $hold] as $k => $v)@if ($v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif @endforeach
    <label class="cari"><x-ico n="cari" /><span class="sr">{{ __('Search orders') }}</span><input type="search" name="search" value="{{ $f['search'] }}" placeholder="{{ __('Order number, name, phone or product') }}"></label>
    <button type="button" class="bt btn-tapis" data-buka-tapis aria-expanded="false" aria-controls="tapisan"><x-ico n="tapis" /><span>{{ __('Filter') }}</span>@if ($aktif)<em>{{ $aktif }}</em>@endif</button>
    @can('sales')<span class="ek-d"><a class="bt" href="{{ route('import') }}"><x-ico n="naik" />{{ __('Import') }}</a><a class="bt" href="{{ route('orders.csv', $q) }}"><x-ico n="turun" />{{ __('Export') }}</a></span>@endcan
    <div class="tapisan" id="tapisan">
        @foreach ([[__('Channel'), __('All channels'), 'channel', array_map(fn ($c) => $c['name'], array_filter(config('orderia.channels'), fn ($c, $k) => $c['manual'] || $f['channel'] === $k || in_array($k, $market, true), ARRAY_FILTER_USE_BOTH))], [__('Courier'), __('All couriers'), 'courier', array_map(fn ($c) => __($c['name']), $couriers)], [__('Payment'), __('All payments'), 'pay', Order::payNames()], ...($linked || $market || $f['ship'] ? [[__('Courier booking'), __('All bookings'), 'ship', Order::shipNames()]] : []), ...($gudang->isNotEmpty() ? [[__('Warehouse'), __('All warehouses'), 'warehouse', $gudang->map->name->all()]] : []), ...($sellers->isNotEmpty() && Gate::check('sales') ? [[__('Seller'), __('All sellers'), 'seller', $sellers->map->name->all()]] : [])] as [$n, $any, $k, $opt])
        <select name="{{ $k }}" aria-label="{{ $n }}" data-hantar @class(['pilih' => $f[$k]])><option value="">{{ $any }}</option>@foreach ($opt as $v => $t)<option value="{{ $v }}" @selected($f[$k] === $v)>{{ $t }}</option>@endforeach</select>
        @endforeach
        @if ($aktif || $f['search'])<a class="bt" href="{{ route('orders', array_filter(['tab' => $tab, 'hold' => $hold])) }}"><x-ico n="semula" />{{ __('Reset') }}</a>@endif
    </div>
</form>
@if ($sub)
<nav class="cip" aria-label="{{ __('Needs attention') }}">@foreach ($sub as $k => [$n, $c, $x])<a href="{{ $to($x) }}" @if ((string) $hold === (string) $k) aria-current="page" @endif>{{ $n }} <em>{{ number_format($bil[$c]) }}</em></a>@endforeach</nav>
@endif
<form method="post" action="{{ route('orders.move') }}" data-pukal data-jumlah="{{ $orders->total() }}">@csrf
    <input type="hidden" name="from" value="{{ $tab }}"><input type="hidden" name="all" value="">
    @foreach (['tab' => $tab, 'hold' => $hold] + $f as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
    @if ($orders->isNotEmpty())
    <div class="pukal">
        <label class="tanda-semua"><input type="checkbox" data-semua aria-label="{{ __('Tick every order on this page') }}"><span class="kelabu" data-tiada>{{ __('Tick orders for bulk actions') }}</span><strong data-ada hidden></strong></label>
        @if ($orders->total() > $orders->count())<button type="button" class="ln" data-ambil hidden>{{ __('Choose all :n', ['n' => number_format($orders->total())]) }}</button>@endif
        <div class="kanan">
            @if ($gerak)<button class="bt h" data-perlu disabled><x-ico :n="$gerak[0]" /><span>{{ $gerak[2] }}</span></button>@endif
            @if (in_array($tab, ['new', 'processing']) && Gate::check('stock'))<button class="bt" data-perlu disabled formaction="{{ route('picks.store') }}"><x-ico n="senarai" /><span>{{ __('Pick list') }}</span></button>@endif
            @if ($tempah)<button class="bt" data-perlu disabled formaction="{{ route('shipments.pick') }}"><x-ico n="lori" /><span>{{ __('Book courier') }}</span></button>@endif
            @if ($atur)<button class="bt" data-perlu disabled formaction="{{ route('market.pick') }}"><x-ico n="kedai" /><span>{{ __('Arrange shipment') }}</span></button>@endif
            @if (! in_array($tab, ['cancelled', 'returned', 'hold']))<button class="bt" data-perlu disabled formaction="{{ route('orders.labels') }}" formtarget="_blank"><x-ico n="cetak" /><span>{{ __('Print labels') }}</span></button>@endif
            @can('sales')<a class="bt ek-m" href="{{ route('import') }}"><x-ico n="naik" /><span>{{ __('Import') }}</span></a><a class="bt ek-m" href="{{ route('orders.csv', $q) }}"><x-ico n="turun" /><span>{{ __('Export') }}</span></a>@endcan
        </div>
    </div>
    <div class="kepala" aria-hidden="true"><span>{{ __('Products') }}</span><span>{{ __('Value and payment') }}</span><span>{{ __('Receiver') }}</span><span>{{ __('Courier and tracking') }}</span><span>{{ __('Status') }}</span><span></span></div>
    @endif
    @forelse ($orders as $o)
    <article class="od">
        <div class="oh"><input type="checkbox" name="ids[]" value="{{ $o->id }}" aria-label="{{ __('Tick order #:n', ['n' => $o->number]) }}"><a class="ln" href="{{ route('orders.show', $o) }}">#{{ $o->number }}</a><x-tanda :c="$o->channelInfo()" /><span>{{ $o->channelInfo()['name'] }}</span>@if ($n = $o->ext ?? $o->store?->name)<span class="kelabu ext">{{ $n }}</span>@endif @if ($gudang->isNotEmpty() && $o->warehouse)<span class="kelabu oh-g"><x-ico n="gudang" s="16" />{{ $o->warehouse->name }}</span>@endif<time class="kelabu" datetime="{{ $o->created_at->toIso8601String() }}">{{ bila($o->created_at) }}</time></div>
        <div class="ob">
            <div class="c0">
                @foreach ($o->items->take(3) as $i)<div class="it"><x-pic :p="$i->product" :name="$i->name" /><div><strong>{{ $i->name }}</strong><span class="kelabu">{{ $i->variant ?: $i->sku }}</span></div><b>x {{ $i->qty }}</b></div>@endforeach
                @if ($o->items->count() > 3)<a class="ln" href="{{ route('orders.show', $o) }}">{{ __('and :n more products', ['n' => $o->items->count() - 3]) }}</a>@endif
            </div>
            <div class="c1"><strong>{{ rm($o->total) }}</strong><span class="st b-{{ $o->pay === 'cod' ? 'cod' : ($o->paid_at ? 'ok' : 'low') }}">{{ $o->pay === 'cod' ? __('COD') : ($o->paid_at ? __('Paid') : __('Not paid')) }}</span></div>
            <div class="c2"><span>{{ $o->name }}</span><span class="kelabu">{{ $o->place() }}</span></div>
            <div class="c3"><span>{{ __($o->courierInfo()['name']) }}</span><span class="kelabu">{{ $o->atCounter() ? $o->payName() : ($o->tracking ?: __('No tracking yet')) }}</span>@if ($o->shipment)<span class="st {{ $o->shipment->tone() }}">{{ $o->shipment->stage() }}</span>@elseif ($o->fromMarket())@php([$mt, $mw] = $o->marketStage())@if ($mt)<span class="st {{ $mw }}">{{ $mt }}</span>@endif @endif</div>
            <div class="c4"><span class="st o-{{ $o->hold ? 'hold' : $o->status }}">{{ $o->hold ? Order::holdNames()[$o->hold] : $o->statusName() }}</span>@if ($p = $o->store?->problem)<span class="turun">{{ \App\Support\StoreDesk::problems($o->channelInfo()['name'])[$p][0] }}</span>@endif @if ($o->hold === 'unpaid' && $o->proof)<span class="kelabu">{{ __('Receipt sent') }}</span>@elseif ($o->printed_at && $o->isOpen())<span class="kelabu">{{ __('Label printed') }}</span>@elseif ($o->ship_by && $o->isOpen() && ! $o->hold)<span @class(['kelabu', 'turun' => $o->ship_by->lt(now()->addDay())])>{{ __('Ship by :t', ['t' => str_replace(' ', "\u{a0}", bila($o->ship_by))]) }}</span>@endif</div>
            <div class="c5">
                @if ($o->wantsCancel())<a class="bt l" href="{{ route('orders.show', $o) }}"><x-ico n="mata" /><span>{{ __('Answer') }}</span></a>
                @elseif ($tab === 'hold' && $o->store?->problem)<a class="bt l" href="{{ route('orders.show', $o) }}"><x-ico n="mata" /><span>{{ __('Check') }}</span></a>
                @elseif ($tab === 'ready' && $o->ext && ! $o->arranged_at)<button class="bt l" name="one" value="{{ $o->id }}" formaction="{{ route('market.pick') }}"><x-ico n="lori" /><span>{{ __('Arrange') }}</span></button>
                @elseif ($gerak)<button class="bt l" name="one" value="{{ $o->id }}"><x-ico :n="$gerak[0]" /><span>{{ $gerak[1] }}</span></button>
                @elseif ($o->hold)<a class="bt l" href="{{ route('orders.show', $o) }}"><x-ico :n="['address' => 'pin', 'stock' => 'stok', 'unpaid' => 'bank', 'link' => 'sambung'][$o->hold]" /><span>{{ __('Fix') }}</span></a>
                @else<a class="bt" href="{{ route('orders.show', $o) }}"><x-ico n="mata" /><span>{{ __('View') }}</span></a>@endif
            </div>
        </div>
    </article>
    @empty
    <div class="kosong besar"><x-ico :n="$f['search'] || $aktif ? 'cari' : 'order'" s="40" /><strong>{{ $f['search'] || $aktif ? __('No orders match.') : __('No orders here.') }}</strong>@if ($f['search'] || $aktif)<p>{{ __('Try another word or reset the filter.') }}</p>@elseif ($tab === 'new')@can('sales')<a class="bt h" href="{{ route('orders.create') }}"><x-ico n="tambah" />{{ __('Create an order') }}</a>@endcan @endif</div>
    @endforelse
    {{ $orders->links('pager') }}
    @if ($lama)<a class="ol-l" href="{{ route('past', ['search' => $f['search']]) }}"><i class="ikon-g w-kl"><x-ico n="sejarah" s="20" /></i><span><strong>{{ trans_choice(':n match in old orders|:n matches in old orders', $lama, ['n' => number_format($lama)]) }}</strong><small>{{ __('From the system you used before') }}</small></span><x-ico n="kanan" s="16" /></a>@endif
</form>
</section>
</x-layout>
