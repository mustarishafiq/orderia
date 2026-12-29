@php($jum = $by->sum())
<x-layout :title="__('Pick and pack')" at="pack">
@if ($gudang->isNotEmpty())<form class="pg-b"><x-gudang :all="$gudang" :now="$here?->id" :any="__('All warehouses')" data-hantar /></form>@endif
<div class="g2">
    <div class="gl">
        <form class="kd imb-k" action="{{ route('pack.find') }}" role="search">
            <h2>{{ __('Scan the label to start packing') }}</h2>
            <x-imbas :label="__('Order number or tracking')" :hint="__('Order number or tracking')"><button class="bt h"><x-ico n="kanan" /><span>{{ __('Open') }}</span></button></x-imbas>
            <p class="kelabu">{{ __('A USB or Bluetooth scanner works straight away. On a phone, use the camera.') }}</p>
        </form>
        @if (session('stop'))<div class="kd siap henti"><i><x-ico n="amaran" s="24" /></i><div><strong>{{ __('Put this parcel aside') }}</strong><p>{{ __('Open the order to see what to do with it.') }}</p></div><a class="bt" href="{{ route('orders.show', session('stop')) }}"><x-ico n="mata" />{{ __('View order') }}</a></div>
        @elseif ($last)<div class="kd siap" role="status" data-bunyi="ok"><i><x-ico n="ok" s="24" /></i><div><strong>{{ __('Order #:n is packed', ['n' => $last->number]) }}</strong><p>{{ $last->name }}, {{ __($last->courierInfo()['name']) }}</p></div>
            <a class="bt" href="{{ $last->hasLabel() ? route('shipments.labels', ['one' => $last->id]) : route('orders.labels', ['one' => $last->id]) }}" target="_blank"><x-ico n="cetak" />{{ $last->printed_at ? __('Print label again') : __('Print label') }}</a></div>@endif
        <section class="kd jadual-kd"><div class="kh"><h2>{{ __('Pick lists') }}</h2></div>
            @if ($waiting)
            <form class="sl-baru" method="post" action="{{ route('picks.store') }}">@csrf
                <p><strong>{{ trans_choice(':n order is not in a list yet|:n orders are not in a list yet', $waiting, ['n' => number_format($waiting)]) }}</strong><span class="kelabu">{{ __('The most urgent ones go first.') }}</span></p>
                <select name="take" aria-label="{{ __('Orders in this list') }}">@foreach (array_unique([...array_filter([10, 25, 50, 100, 200], fn ($n) => $n < $waiting), min($waiting, \App\Support\PickDesk::MAX)]) as $n)<option value="{{ $n }}" @selected($n === min($waiting, 50))>{{ trans_choice(':n order|:n orders', $n, ['n' => number_format($n)]) }}</option>@endforeach</select>
                <button class="bt h"><x-ico n="senarai" /><span>{{ __('Make a pick list') }}</span></button>
            </form>
            @endif
            @forelse ($lists as $l)
            @php($s = $sum[$l->id])
            <a class="sl-b" href="{{ route('picks.show', $l) }}"><strong class="sl-k">{{ $l->code() }}</strong><div class="sl-m"><div class="du"><span>{{ __(':a of :b units picked', ['a' => number_format($s['got']), 'b' => number_format($s['need'])]) }}</span><span class="kelabu">{{ $s['need'] ? floor($s['got'] / $s['need'] * 100) : 0 }}%</span></div><div class="bar"><i class="b-ok" style="width: {{ $s['need'] ? $s['got'] / $s['need'] * 100 : 0 }}%"></i></div><span class="kelabu">{{ trans_choice(':n order to pack|:n orders to pack', $l->todo, ['n' => number_format($l->todo)]) }}, {{ $l->user?->name ?? '-' }}{{ $gudang->isNotEmpty() && ! $here && $l->warehouse ? ', '.$l->warehouse->name : '' }}</span></div><x-ico n="kanan" /></a>
            @empty
            <div class="kosong"><x-ico n="senarai" s="34" /><strong>{{ __('No pick list is open') }}</strong><p>{{ $waiting ? __('Make one to collect the goods for many orders in one trip.') : __('Process some new orders first. Their goods can then be collected in one trip.') }}</p>@unless ($waiting)<a class="bt" href="{{ route('orders') }}"><x-ico n="order" />{{ __('View new orders') }}</a>@endunless</div>
            @endforelse
        </section>
    </div>
    <section class="kd"><h2>{{ __('Packed today') }}</h2>
        <div class="dua-k"><div><b>{{ number_format($jum) }}</b><span>{{ __('Packed') }}</span></div><a href="{{ route('orders', ['tab' => 'processing']) }}"><b>{{ number_format($todo) }}</b><span>{{ __('Still to pack') }}</span></a></div>
        @if ($by->isEmpty())<p class="kelabu jarak-a">{{ __('Who packed what shows up here through the day.') }}</p>
        @else<div class="baris jarak-a">@foreach ($by as $id => $n)<div class="pr"><x-muka :u="$people[$id] ?? null" s="44" /><div><strong>{{ $people[$id]->name ?? __('Automatic') }}</strong><div class="bar"><i class="b-ok" style="width: {{ $n / $by->max() * 100 }}%"></i></div></div><strong>{{ number_format($n) }}</strong></div>@endforeach</div>@endif
    </section>
</div>
</x-layout>
