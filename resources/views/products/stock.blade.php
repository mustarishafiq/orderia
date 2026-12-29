<x-layout :title="__('Stock')" at="stock">
<section class="kd jadual-kd">
    <div class="tabs">@foreach (array_diff_key($tabs, ['off' => 1]) as $k => [$n, $b])<a href="{{ route('stock', array_filter(['tab' => $k === 'all' ? null : $k, 'search' => $search])) }}" @if ($tab === $k) aria-current="page" @endif>{{ $n }}<em>{{ number_format($b) }}</em></a>@endforeach</div>
    <form class="cari-baris" role="search">@if ($tab !== 'all')<input type="hidden" name="tab" value="{{ $tab }}">@endif
        <label class="cari"><x-ico n="cari" /><span class="sr">{{ __('Search products') }}</span><input type="search" name="search" value="{{ $search }}" placeholder="{{ __('Product name or SKU') }}"></label>
        <a class="bt" href="{{ route('stock.history') }}"><x-ico n="jam" />{{ __('Stock history') }}</a>@can('admin')<a class="bt l" href="{{ route('purchases') }}"><x-ico n="troli" />{{ __('What to buy') }}</a>@endcan</form>
    @if ($products->isNotEmpty())
    <div class="tb ts th" aria-hidden="true"><span>{{ __('Product') }}</span><span>{{ __('On the shelf') }}</span><span>{{ __('Reserved') }}</span><span>{{ __('Can be sold') }}</span><span>{{ __('Minimum') }}</span><span>{{ __('Status') }}</span><span></span></div>
    @endif
    @forelse ($products as $p)
    <div class="tb ts"><div class="nm"><x-pic :p="$p" /><div><strong>{{ $p->name }}</strong><span class="kelabu">{{ $p->variant ? $p->variant.', ' : '' }}{{ $p->sku }}</span></div></div><span class="oh2"><small>{{ __('On the shelf') }}</small>{{ number_format($p->on_hand) }}</span><span class="rs"><small>{{ __('Reserved') }}</small>{{ number_format($p->reserved) }}</span><strong class="bj"><small>{{ __('Can be sold') }} </small>{{ number_format($p->free()) }}<span> {{ __('units') }}</span></strong><span class="mn">{{ number_format($p->low_at) }}</span><span class="lv"><span class="st s-{{ $p->level() }}">{{ $p->levelName() }}</span></span>
        <span class="ak">@can('stock')<button type="button" class="bt x" data-laras="out" data-id="{{ $p->id }}" data-nama="{{ trim($p->name.' '.$p->variant) }}" data-ada="{{ $p->on_hand }}" aria-label="{{ __('Take out :p', ['p' => $p->name]) }}"><x-ico n="tolak" /></button><button type="button" class="bt l" data-laras="in" data-id="{{ $p->id }}" data-nama="{{ trim($p->name.' '.$p->variant) }}" data-ada="{{ $p->on_hand }}" aria-label="{{ __('Add :p', ['p' => $p->name]) }}"><x-ico n="tambah" /></button>@endcan</span></div>
    @empty
    <div class="kosong besar"><x-ico n="stok" s="40" /><strong>{{ $tab === 'low' || $tab === 'out' ? __('All good, nothing to top up.') : __('No products match.') }}</strong></div>
    @endforelse
    {{ $products->links('pager') }}
</section>
@can('stock')
<x-panel id="p-laras" :title="__('Change stock')"><form method="post" data-url="{{ route('stock.adjust', '__') }}">@csrf
    <p><strong data-nama></strong><br><span class="kelabu">{{ __('On the shelf') }}: <span data-ada></span></span></p>
    <div class="tiga">@foreach (['in' => ['tambah', __('Add')], 'out' => ['tolak', __('Take out')], 'count' => ['semula', __('Recount')]] as $k => [$i, $n])<label><input type="radio" name="kind" value="{{ $k }}" @checked($k === 'in')><x-ico :n="$i" /><span>{{ $n }}</span></label>@endforeach</div>
    <label class="md">{{ __('Quantity') }}<input type="number" name="qty" required min="0" max="9999999" inputmode="numeric"></label>
    <label class="md"><span>{{ __('Note') }} <small>{{ __('(optional)') }}</small></span><input name="note" maxlength="200" placeholder="{{ __('Example: from supplier, damaged') }}"></label>
    <div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="silang" />{{ __('Close') }}</button><button class="bt h"><x-ico n="ok" />{{ __('Save stock') }}</button></div></form></x-panel>
@endcan
</x-layout>
