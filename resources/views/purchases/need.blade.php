<x-layout :title="__('Purchases')" at="purchases">
<section class="kd jadual-kd">
    @include('purchases.tabs')
    <div class="cari-baris"><p class="kelabu cari">{{ __('Based on sales in the last 30 days. The quantity lasts :n days after the goods arrive.', ['n' => \App\Support\PurchaseDesk::COVER]) }}</p><a class="bt h rk" href="{{ route('purchases.create') }}"><x-ico n="tambah" /><span>{{ __('New purchase') }}</span></a></div>
    @if ($groups->isEmpty())<div class="kosong besar"><x-ico n="ok" s="40" /><strong>{{ __('Nothing to buy right now.') }}</strong><p>{{ __('Products show up here before they run out.') }}</p></div>@endif
</section>
@foreach ($groups as $id => $rows)
@php($s = $suppliers[$id] ?? null)
<form class="kd jadual-kd cadang" method="post" action="{{ route('purchases.pick') }}" data-cadang>@csrf
    <div class="cdg">
        @if ($s)<x-muka :u="$s" s="44" /><div><h2>{{ $s->name }}</h2><span class="kelabu">{{ trans_choice(':n product|:n products', $rows->count(), ['n' => $rows->count()]) }}, {{ __('arrives in :n days', ['n' => $s->lead_days]) }}</span></div><input type="hidden" name="supplier_id" value="{{ $s->id }}">
        @else<i class="ikon-b"><x-ico n="orang" /></i><div><h2>{{ __('No supplier yet') }}</h2><span class="kelabu">{{ trans_choice(':n product|:n products', $rows->count(), ['n' => $rows->count()]) }}</span></div>
        @if ($suppliers->isNotEmpty())<select name="supplier_id" aria-label="{{ __('Supplier') }}"><option value="">{{ __('Choose a supplier') }}</option>@foreach ($suppliers as $x)<option value="{{ $x->id }}">{{ $x->name }}</option>@endforeach</select>@endif @endif
        <div class="cdg-j"><small>{{ __('Estimate') }}</small><strong data-jumlah-c>{{ rm(0) }}</strong></div>
        <button class="bt h" data-buat><x-ico n="troli" />{{ __('Create purchase') }}</button>
    </div>
    <div class="tb tb-n th" aria-hidden="true"><span></span><span>{{ __('Product') }}</span><span>{{ __('Can be sold') }}</span><span>{{ __('Sells a day') }}</span><span>{{ __('On the way') }}</span><span>{{ __('Buy') }}</span></div>
    @foreach ($rows as $x)
    @php($k = trim($x->p->name.' '.$x->p->variant))
    <div class="tb tb-n" data-c="{{ $x->cost }}"><input type="checkbox" name="ids[]" value="{{ $x->p->id }}" aria-label="{{ __('Buy :p', ['p' => $k]) }}" @checked(! $x->draft)>
        <div class="nm"><x-pic :p="$x->p" s="48" /><div><strong>{{ $x->p->name }}</strong><span class="kelabu">{{ $x->p->variant ? $x->p->variant.', ' : '' }}{{ $x->p->sku }}</span></div></div>
        <div class="bk2"><strong @class(['turun' => $x->ready <= 0])>{{ number_format($x->ready) }}<span class="un"> {{ __('units') }}</span></strong><small @class(['kelabu', 'turun' => $x->days !== null && $x->days <= 3])>{{ $x->ready < 0 ? __('orders are waiting') : ($x->days === null ? __('no recent sales') : ($x->days ? trans_choice('for :n day|for :n days', $x->days, ['n' => $x->days]) : __('runs out today'))) }}</small></div>
        <div class="lj"><small>{{ __('Sells a day') }}</small>{{ $x->day ? number_format($x->day, $x->day < 10 ? 1 : 0) : '-' }}</div>
        <div @class(['dt', 'tiada' => ! $x->coming && ! $x->draft])><small>{{ __('On the way') }} </small>{{ $x->coming ? number_format($x->coming) : '-' }}@if ($x->draft) <span class="st">{{ __('Draft :n', ['n' => number_format($x->draft)]) }}</span>@endif</div>
        <div class="bil"><button type="button" class="bt" data-langkah="-1" aria-label="{{ __('Less :p', ['p' => $k]) }}"><x-ico n="tolak" /></button><input type="number" name="qty[{{ $x->p->id }}]" min="1" max="999999" inputmode="numeric" value="{{ $x->buy }}" aria-label="{{ __('Quantity of :p', ['p' => $k]) }}"><button type="button" class="bt" data-langkah="1" aria-label="{{ __('More :p', ['p' => $k]) }}"><x-ico n="tambah" /></button></div></div>
    @endforeach
</form>
@endforeach
@if ($more)<p class="kelabu">{{ __(':n more products show up after these are ordered.', ['n' => number_format($more)]) }}</p>@endif
</x-layout>
