@php($names = ['live' => [__('Running'), 's-ok'], 'soon' => [__('Not started'), 's-low'], 'ended' => [__('Ended'), ''], 'off' => [__('Off'), '']])
@php($admin = Gate::check('admin'))
<x-layout :title="__('Promotions')" at="promotions">
<section class="kd jadual-kd">
    <div class="atas-k"><nav class="tabs" aria-label="{{ __('Promotions') }}">@foreach ($tabs as $k => [$n, $b])<a href="{{ route('promotions', array_filter(['tab' => $k === 'codes' ? null : $k])) }}" @if ($tab === $k) aria-current="page" @endif>{{ $n }}<em>{{ number_format($b) }}</em></a>@endforeach</nav></div>
    @if ($list->isNotEmpty())<div class="lagi-s"><p class="kelabu">{{ ['codes' => __('The buyer gives the code, and it comes off the price of the products.'), 'sales' => __('Prices drop by themselves on these dates, for manual orders and the counter.'), 'wholesale' => __('The price per unit drops when one order takes enough of the same product.')][$tab] }}</p>@if ($admin) @if ($tab === 'sales')<a class="bt h" href="{{ route('promos.create') }}"><x-ico n="tambah" />{{ __('Add promotion') }}</a>@elseif ($tab === 'codes')<button type="button" class="bt h" data-buka="p-baru"><x-ico n="tambah" />{{ __('Add code') }}</button>@else<button type="button" class="bt h" data-buka="p-produk"><x-ico n="tambah" />{{ __('Add product') }}</button>@endif @endif</div>@endif
    @foreach ($list as $x)
    @if ($tab === 'codes')
    @php($st = $x->max_uses && $x->used >= $x->max_uses && $x->state() === 'live' ? [__('Used up'), 's-out'] : $names[$x->state()])
    <div @class(['pm', 'tutup' => in_array($x->state(), ['off', 'ended'], true)])>
        <span class="tkt {{ $x->state() }}"><b>{{ $x->offText() }}</b><small>{{ __('off') }}</small></span>
        <div class="pm-n"><strong class="kod-t">{{ $x->code }}</strong><span class="kelabu">{{ Str::ucfirst(implode(', ', array_map(Str::lcfirst(...), $x->says()))) ?: __('No conditions') }}</span></div>
        <div class="pm-t"><span class="st {{ $st[1] }}">{{ $st[0] }}</span><small>{{ $x->dates() }}</small></div>
        <div class="pm-u"><b>{{ $x->max_uses ? __(':a of :b used', ['a' => number_format($x->used), 'b' => number_format($x->max_uses)]) : trans_choice('Used once|Used :n times', $x->used, ['n' => number_format($x->used)]) }}</b><small>{{ __('Sales :rm', ['rm' => rm((int) $x->sales)]) }}</small>@if ($x->max_uses)<i class="pm-b"><i style="width:{{ min(100, round($x->used / $x->max_uses * 100)) }}%"></i></i>@endif</div>
        @if ($admin)<div class="pm-k">@if ($x->state() !== 'ended')<form method="post" action="{{ route('coupons.update', $x) }}" class="suis">@csrf @method('put')<input type="hidden" name="flip" value="1"><input type="checkbox" name="active" value="1" data-hantar @checked($x->active) aria-label="{{ __('Code :c on', ['c' => $x->code]) }}"></form>@endif<button type="button" class="bt" data-buka="p-k{{ $x->id }}" aria-label="{{ __('Edit :p', ['p' => $x->code]) }}"><x-ico n="ubah" /></button></div>@endif
    </div>
    @elseif ($tab === 'sales')
    @php($st = $names[$x->state()]) @php($j = $sold[$x->id] ?? null)
    <div @class(['pm', 'tutup' => in_array($x->state(), ['off', 'ended'], true)])>
        <span class="tkt {{ $x->state() }}"><b>{{ $x->offText() }}</b><small>{{ __('off') }}</small></span>
        <div class="pm-n"><strong>{{ $x->name }}</strong>@if ($x->everything)<span class="kelabu">{{ __('Every product') }}</span>@else<span class="pm-g">@foreach ($x->products->take(5) as $g)<x-pic :p="$g" s="30" />@endforeach<small>{{ $x->products->count() === 1 ? trim($x->products[0]->name.' '.$x->products[0]->variant) : __(':n products', ['n' => $x->products->count()]) }}</small></span>@endif</div>
        <div class="pm-t"><span class="st {{ $st[1] }}">{{ $st[0] }}</span><small>{{ $x->dates() }}</small></div>
        <div class="pm-u"><b>{{ trans_choice(':n unit sold|:n units sold', $j->units ?? 0, ['n' => number_format($j->units ?? 0)]) }}</b><small>{{ __('Sales :rm', ['rm' => rm((int) ($j->sales ?? 0))]) }}</small></div>
        @if ($admin)<div class="pm-k">@if ($x->state() !== 'ended')<form method="post" action="{{ route('promos.update', $x) }}" class="suis">@csrf @method('put')<input type="hidden" name="flip" value="1"><input type="checkbox" name="active" value="1" data-hantar @checked($x->active) aria-label="{{ __('Promotion :p on', ['p' => $x->name]) }}"></form>@endif<a class="bt" href="{{ route('promos.edit', $x) }}" aria-label="{{ __('Edit :p', ['p' => $x->name]) }}"><x-ico n="ubah" /></a></div>@endif
    </div>
    @else
    @php($j = $sold[$x->id] ?? null)
    <div @class(['pm', 'pm-w', 'tutup' => ! $x->active])>
        <x-pic :p="$x" s="52" />
        <div class="pm-n"><strong>{{ $x->name }}</strong><span class="kelabu">{{ $x->variant ? $x->variant.', ' : '' }}{{ __('usual price :rm', ['rm' => rm($x->price)]) }}</span></div>
        <ul class="tg-l">@foreach ($tiers[$x->id] as $t)<li><small>{{ __('From :n units', ['n' => number_format($t->min_qty)]) }}</small><b>{{ rm($t->price) }}</b></li>@endforeach</ul>
        <div class="pm-u"><b>{{ trans_choice(':n unit sold|:n units sold', $j->units ?? 0, ['n' => number_format($j->units ?? 0)]) }}</b><small>{{ __('Sales :rm', ['rm' => rm((int) ($j->sales ?? 0))]) }}</small></div>
        @if ($admin)<div class="pm-k"><a class="bt" href="{{ route('wholesale.edit', $x) }}" aria-label="{{ __('Edit :p', ['p' => $x->name]) }}"><x-ico n="ubah" /></a></div>@endif
    </div>
    @endif
    @endforeach
    @if ($list->isEmpty())
    <div class="kosong besar"><x-ico :n="['codes' => 'tag', 'sales' => 'kalendar', 'wholesale' => 'set'][$tab]" s="40" /><strong>{{ ['codes' => __('No discount codes yet.'), 'sales' => __('No promotions yet.'), 'wholesale' => __('No wholesale prices yet.')][$tab] }}</strong><p>{{ ['codes' => __('Give buyers a code such as RAYA10. You set the discount, the dates and how many times it can be used.'), 'sales' => __('Choose the products, the discount and the dates. The price goes down and comes back by itself.'), 'wholesale' => __('For example, RM18.90 each, but RM16.50 each from 12 units.')][$tab] }}</p>
        @if ($admin) @if ($tab === 'sales')<a class="bt h" href="{{ route('promos.create') }}"><x-ico n="tambah" />{{ __('Add promotion') }}</a>@else<button type="button" class="bt h" data-buka="{{ $tab === 'codes' ? 'p-baru' : 'p-produk' }}"><x-ico n="tambah" />{{ $tab === 'codes' ? __('Add code') : __('Choose a product') }}</button>@endif @endif</div>
    @endif
    {{ $list->links('pager') }}
</section>
@if ($admin && $tab === 'codes')
<x-panel id="p-baru" :title="__('Add code')" wide><form method="post" action="{{ route('coupons.store') }}" data-potongan>@csrf @include('promotions.kod', ['x' => null])
    <div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="silang" />{{ __('Close') }}</button><button class="bt h"><x-ico n="ok" />{{ __('Save') }}</button></div></form></x-panel>
@foreach ($list as $x)
<x-panel :id="'p-k'.$x->id" :title="__('Edit :p', ['p' => $x->code])" wide><form method="post" action="{{ route('coupons.update', $x) }}" data-potongan>@csrf @method('put') @include('promotions.kod')
    <div class="panel-bawah"><button class="bt x kiri-b" formaction="{{ route('coupons.destroy', $x) }}" name="_method" value="delete" formnovalidate><x-ico n="silang" />{{ __('Delete') }}</button><button class="bt h"><x-ico n="ok" />{{ __('Save') }}</button></div></form></x-panel>
@endforeach
@elseif ($admin && $tab === 'wholesale')
<x-panel id="p-produk" :title="__('Choose a product')" wide>
    <label class="cari"><x-ico n="cari" /><span class="sr">{{ __('Search products') }}</span><input type="search" data-cari-pdn placeholder="{{ __('Product name or SKU') }}"></label>
    <div class="padanan">@foreach ($products as $x)<a class="pdn" href="{{ route('wholesale.edit', $x) }}" data-kata="{{ Str::lower("$x->name $x->variant $x->sku") }}"><x-pic :p="$x" s="44" /><span><strong>{{ $x->name }}</strong><small>{{ $x->variant ?: $x->sku }}</small></span><b>{{ rm($x->price) }}</b><x-ico n="kanan" /></a>@endforeach</div>
    <p class="kosong" data-tiada-pdn @if ($products->isNotEmpty()) hidden @endif>{{ $products->isEmpty() ? __('No products yet.') : __('No products match.') }}</p>
</x-panel>
@endif
</x-layout>
