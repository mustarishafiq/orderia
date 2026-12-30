@php($banyak = $gudang->count() > 1)
<x-layout :title="$p->name" at="stock" :back="route('stock')">
<section class="kd profil sp"><x-pic :p="$p" s="76" />
    <div><h2>{{ trim($p->name.' '.$p->variant) }}</h2><span class="kelabu">{{ $p->sku }}</span><span class="st s-{{ $p->active ? $p->level() : 'off' }}">{{ $p->active ? $p->levelName() : __('Not sold') }}</span></div>
    <dl class="tiga-n sp-n"><div class="ka"><dt>{{ __('Can be sold') }}</dt><dd>{{ number_format($p->free()) }}</dd></div><div><dt>{{ __('On the shelf') }}</dt><dd>{{ number_format($p->on_hand) }}</dd></div><div><dt>{{ __('Reserved') }}</dt><dd>{{ number_format($p->reserved) }}</dd></div></dl>
</section>
<div class="gl">
    <section class="kd jadual-kd"><div class="kh"><h2>{{ $banyak ? __('In each warehouse') : __('On the shelf') }}</h2>@if ($banyak && $p->free() > 0)@can('stock')<a class="bt l" href="{{ route('transfers.create', ['product' => $p->id, 'from' => $p->stocks->sortByDesc(fn ($s) => $s->free())->first()?->warehouse_id]) }}"><x-ico n="pindah" />{{ __('Move stock') }}</a>@endcan @endif</div>
        @foreach ($gudang as $w)
        @php($s = $p->stocks->firstWhere('warehouse_id', $w->id))
        <div class="gd-p"><i class="ikon-g"><x-ico n="gudang" s="22" /></i>
            <div class="gd-n"><strong>{{ $w->name }}</strong>@can('stock')<button type="button" class="ln" data-buka="p-rak{{ $w->id }}">{{ $s?->shelf ? $p::shelfName($s->shelf) : __('Set the shelf') }}</button>@elseif ($s?->shelf)<span class="kelabu">{{ $p::shelfName($s->shelf) }}</span>@endcan @if ($n = (int) ($jalan[$w->id] ?? 0))<span class="st s-low">{{ __(':n on the way', ['n' => number_format($n)]) }}</span>@endif</div>
            <dl><div><dt>{{ __('Can be sold') }}</dt><dd>{{ number_format($s?->free() ?? 0) }}</dd></div><div><dt>{{ __('On the shelf') }}</dt><dd>{{ number_format($s->on_hand ?? 0) }}</dd></div><div><dt>{{ __('Reserved') }}</dt><dd>{{ number_format($s->reserved ?? 0) }}</dd></div></dl>
            @can('stock')<span class="ak"><x-laras-btn :p="$p" :ada="$s->on_hand ?? 0" :w="$banyak ? $w : null" /></span>@endcan</div>
        @endforeach
    </section>
    <section class="kd"><h2>{{ __('Latest changes') }}</h2>
        @if ($moves->isEmpty())<p class="kelabu">{{ __('No stock changes yet.') }}</p>@else
        <div class="baris">@foreach ($moves as $m)<div class="pr"><div><strong>{{ $m->kindName() }}@if ($m->order) <a class="ln" href="{{ route('orders.show', $m->order) }}">#{{ $m->order->number }}</a>@endif</strong><span class="kelabu">{{ $banyak && $m->warehouse ? $m->warehouse->name.', ' : '' }}{{ bila($m->created_at) }}</span></div><strong @class(['naik' => $m->qty > 0, 'turun' => $m->qty < 0])>{{ $m->qty > 0 ? '+' : '' }}{{ number_format($m->qty) }}</strong></div>@endforeach</div>
        <a class="bt jarak-a" href="{{ route('stock.history', ['product' => $p->id]) }}"><x-ico n="jam" />{{ __('Full history') }}</a>@endif</section>
</div>
@can('stock')
@foreach ($gudang as $w)
<x-panel :id="'p-rak'.$w->id" :title="__('Shelf in :w', ['w' => $w->name])"><form method="post" action="{{ route('stock.shelf', $p) }}">@csrf @method('put')<input type="hidden" name="warehouse" value="{{ $w->id }}">
    <label class="md">{{ __('Shelf') }}<input name="shelf" maxlength="30" placeholder="{{ __('Example: A-03') }}" value="{{ $p->shelfAt($w->id) }}"></label><p class="kelabu">{{ __('Pick lists are sorted by shelf, so the walk through the store is short.') }}</p>
    <div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="silang" />{{ __('Close') }}</button><button class="bt h"><x-ico n="ok" />{{ __('Save') }}</button></div></form></x-panel>
@endforeach
@endcan
<x-laras />
</x-layout>
