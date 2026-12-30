@php($isi = is_array(old('tiers')) ? array_map(fn ($x) => [$x['qty'] ?? '', $x['price'] ?? ''], array_values(old('tiers'))) : ($tiers->isEmpty() ? [['', '']] : $tiers->map(fn ($t) => [$t->min_qty, number_format($t->price / 100, 2, '.', '')])->all()))
<x-layout :title="__('Wholesale prices')" at="promotions" :back="route('promotions', ['tab' => 'wholesale'])">
<form method="post" action="{{ route('wholesale.update', $p) }}" class="gm" data-borong="{{ json_encode($isi) }}" data-harga="{{ $p->price }}" data-kos="{{ $p->unitCost() }}" data-had="{{ \App\Models\PriceTier::MAX }}">@csrf @method('put')
    <section class="kd"><h2>{{ __('Price by quantity') }}</h2><p class="kelabu">{{ __('Counted for one product in one order. If a promotion is cheaper, the buyer gets the promotion price.') }}</p>
        <div class="bg-l" data-tangga></div>
        <template><div class="bg-r"><label class="md"><span>{{ __('From how many units') }}</span><input type="number" min="2" max="9999" required inputmode="numeric" data-q></label><label class="md"><span>{{ __('Price each (RM)') }}</span><input required inputmode="decimal" pattern="[0-9]+(\.[0-9]{1,2})?" autocomplete="off" data-h></label><button type="button" class="bt x kotak" data-buang-t aria-label="{{ __('Remove') }}"><x-ico n="silang" /></button></div></template>
        <button type="button" class="bt l" data-tambah-t><x-ico n="tambah" />{{ __('Add a step') }}</button></section>
    <section class="kd ringkas">
        <div class="pr bg-p"><x-pic :p="$p" s="56" /><div><strong>{{ $p->name }}</strong><span class="kelabu">{{ $p->variant ?: $p->sku }}</span></div></div>
        <div class="hb hb-t"><div class="hb-h"><span>{{ __('Units') }}</span><span>{{ __('Price each') }}</span><span>{{ __('Profit each') }}</span></div><div data-hasil></div></div>
        <p class="nota-kos merah" data-rugi-t hidden><x-ico n="amaran" s="18" /><span>{{ __('One of these prices is below cost.') }}</span></p>
        <div class="simpan-b"><button class="bt h"><x-ico n="ok" />{{ __('Save prices') }}</button></div>
    </section>
</form>
</x-layout>
