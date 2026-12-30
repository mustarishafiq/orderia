@php($semua = (string) old('everything', $p->exists ? (int) $p->everything : 1) === '1')
@php($ada = collect(old('products', $p->exists ? $p->products->modelKeys() : []))->map(fn ($i) => (int) $i)->flip())
<x-layout :title="$p->exists ? __('Edit promotion') : __('New promotion')" at="promotions" :back="route('promotions', ['tab' => 'sales'])">
<form method="post" action="{{ $p->exists ? route('promos.update', $p) : route('promos.store') }}" class="gm" data-promo data-potongan>@csrf @if ($p->exists) @method('put') @endif
    <div class="gl">
        <section class="kd"><h2>{{ __('Promotion details') }}</h2>
            <div class="medan2">
                <label class="md pj">{{ __('Name') }}<input name="name" required maxlength="60" placeholder="{{ __('Example: Payday sale') }}" value="{{ old('name', $p->name) }}"></label>
                <div class="pj"><x-potongan :x="$p" /></div>
                <label class="md">{{ __('Starts') }}<input type="date" name="starts_on" required value="{{ old('starts_on', $p->starts_on->toDateString()) }}"></label>
                <label class="md"><span>{{ __('Last day') }} <small>{{ __('(optional)') }}</small></span><input type="date" name="ends_on" value="{{ old('ends_on', $p->ends_on?->toDateString()) }}"></label>
            </div></section>
        <section class="kd"><h2>{{ __('Products on promotion') }}</h2>
            <div class="kn-c dua2 pr-p">@foreach ([1 => ['kedai', 'ka', __('Every product')], 0 => ['kotak', 'kc', __('Only some')]] as $v => [$i, $w, $n])<label><input type="radio" name="everything" value="{{ $v }}" @checked($semua === (bool) $v)><i class="{{ $w }}"><x-ico :n="$i" s="22" /></i><span>{{ $n }}</span></label>@endforeach</div>
            <div data-pilih-p @if ($semua) hidden @endif>
                <label class="cari jarak-a"><x-ico n="cari" /><span class="sr">{{ __('Search products') }}</span><input type="search" data-cari-pdn placeholder="{{ __('Product name or SKU') }}"></label>
                <div class="padanan dua-p">@foreach ($products as $x)<label class="pdn" data-kata="{{ Str::lower("$x->name $x->variant $x->sku") }}" data-harga="{{ $x->price }}"><input type="checkbox" class="sr" name="products[]" value="{{ $x->id }}" @checked($ada->has($x->id))><x-pic :p="$x" s="44" /><span><strong>{{ $x->name }}</strong><small>{{ $x->variant ? $x->variant.', ' : '' }}{{ rm($x->price) }}</small></span><em><x-ico n="ok" s="15" w="3" /></em></label>@endforeach</div>
                <p class="kosong" data-tiada-pdn hidden>{{ __('No products match.') }}</p>
            </div></section>
    </div>
    <section class="kd ringkas"><h2>{{ __('New prices') }}</h2>
        <div class="hb" data-contoh></div>
        <p class="kelabu" data-tiada-c>{{ __('Fill in the discount to see the prices.') }}</p>
        <p class="nota-kos" data-murah hidden><x-ico n="amaran" s="18" /><span>{{ __('Products cheaper than this discount keep their usual price.') }}</span></p>
        <div class="simpan-b">@if ($p->exists)<button type="button" class="bt x" data-buka="p-buang"><x-ico n="silang" />{{ __('Delete') }}</button>@endif<button class="bt h"><x-ico n="ok" />{{ $p->exists ? __('Save') : __('Save promotion') }}</button></div>
    </section>
</form>
@if ($p->exists)
<x-panel id="p-buang" :title="__('Delete this promotion?')"><form method="post" action="{{ route('promos.destroy', $p) }}">@csrf @method('delete')
    <p>{{ __('Prices go back to usual at once. Orders already made keep their price.') }}</p>
    <div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="kiri" />{{ __('Back') }}</button><button class="bt x"><x-ico n="silang" />{{ __('Delete') }}</button></div></form></x-panel>
@endif
</x-layout>
