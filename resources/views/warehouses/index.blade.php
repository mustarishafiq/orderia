@php($admin = Gate::check('admin'))
<x-layout :title="__('Warehouses')" at="warehouses" :back="$many ? null : route('settings')">
<section class="kd jadual-kd"><div class="kh"><h2>{{ __('Your warehouses') }}</h2>@if ($admin)<button type="button" class="bt {{ $many ? 'l' : 'h' }}" data-buka="p-baru"><x-ico n="tambah" />{{ __('Add warehouse') }}</button>@endif</div>
    @foreach ($all as $w)
    @php($u = $units[$w->id] ?? null) @php($utama = $w->active && $loop->first)
    <div @class(['gd', 'tutup' => ! $w->active])><i class="ikon-g"><x-ico n="gudang" s="24" /></i>
        <div class="gd-n">@if ($w->active)<a class="tj" href="{{ route('stock', ['warehouse' => $w->id]) }}" title="{{ __('Stock in :w', ['w' => $w->name]) }}"><strong>{{ $w->name }}</strong></a>@else<strong>{{ $w->name }}</strong>@endif @if (! $w->active)<span class="st">{{ __('Closed') }}</span>@elseif ($utama && $many)<span class="st o-new">{{ __('First choice') }}</span>@endif<span class="kelabu">{{ $w->place() ?: __('No address yet') }}</span></div>
        @if ($w->active)<dl><div><dt>{{ __('Units') }}</dt><dd>{{ number_format($u->n ?? 0) }}</dd></div><div><dt>{{ __('Products') }}</dt><dd>{{ number_format($u->kinds ?? 0) }}</dd></div><div><dt>{{ __('To pack') }}</dt><dd>{{ number_format($todo[$w->id] ?? 0) }}</dd></div></dl>@endif
        <div class="ak">@if ($admin && $w->active && ! $loop->first)<form method="post" action="{{ route('warehouses.raise', $w) }}">@csrf<button class="bt" aria-label="{{ __('Move :w up', ['w' => $w->name]) }}" title="{{ __('Move up') }}"><x-ico n="atas" /></button></form>@endif @if ($admin)<button type="button" class="bt" data-buka="p-g{{ $w->id }}" aria-label="{{ __('Edit :n', ['n' => $w->name]) }}"><x-ico n="ubah" /></button>@endif</div></div>
    @endforeach
    <p class="gd-k kelabu">{{ $many ? __('An order goes out from a warehouse in the buyer\'s state when it has everything, otherwise from the highest one in this list that does.') : __('Keep stock in more than one place? Add the other place here. Stock, pick lists and courier pickups are then kept apart for each one.') }}</p>
</section>
@if ($many || $moves->total())
<section class="kd jadual-kd"><div class="kh"><h2>{{ __('Stock moved between warehouses') }}</h2>@if ($many)<a class="bt h" href="{{ route('transfers.create') }}"><x-ico n="pindah" />{{ __('Move stock') }}</a>@endif</div>
    @forelse ($moves as $t)
    @php([$nama, $warna] = $t->stage())
    <a class="pd" href="{{ route('transfers.show', $t) }}"><span class="tindih">@foreach ($t->items->take(3) as $i)<x-pic :p="$i->product" s="42" />@endforeach</span>
        <div class="pd-n"><strong>{{ $t->from->name }}<x-ico n="kanan" s="16" />{{ $t->to->name }}</strong><span class="kelabu">{{ $t->code() }}, {{ trans_choice(':n unit|:n units', (int) $t->items->sum('qty'), ['n' => number_format($t->items->sum('qty'))]) }}, {{ bila($t->created_at) }}</span></div><span class="st {{ $warna }}">{{ $nama }}</span><x-ico n="kanan" s="18" /></a>
    @empty<div class="kosong"><x-ico n="pindah" s="34" /><strong>{{ __('Nothing has been moved yet') }}</strong><p>{{ __('Move stock when one warehouse runs low and another has plenty.') }}</p></div>@endforelse
    {{ $moves->links('pager') }}
</section>
@endif
@if ($admin)
<x-panel id="p-baru" :title="__('Add warehouse')" wide><form method="post" action="{{ route('warehouses.store') }}">@csrf @include('warehouses.fields', ['w' => null])<div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="silang" />{{ __('Close') }}</button><button class="bt h"><x-ico n="ok" />{{ __('Save warehouse') }}</button></div></form></x-panel>
@foreach ($all as $w)
<x-panel :id="'p-g'.$w->id" :title="__('Edit warehouse')" wide><form method="post" action="{{ route('warehouses.update', $w) }}">@csrf @method('put') @include('warehouses.fields')
    <div class="panel-bawah">@if (! $w->active || $many)<button class="bt {{ $w->active ? 'x' : '' }} kiri-b" formaction="{{ route('warehouses.toggle', $w) }}" name="_method" value="post" formnovalidate><x-ico :n="$w->active ? 'silang' : 'semula'" />{{ $w->active ? __('Close warehouse') : __('Open again') }}</button>@endif<button class="bt h"><x-ico n="ok" />{{ __('Save') }}</button></div></form></x-panel>
@endforeach
@endif
</x-layout>
