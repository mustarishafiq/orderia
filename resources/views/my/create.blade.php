@php($k1 = old('courier', $auto ? 'auto' : array_key_first($couriers)))
<x-layout :title="__('New order')" at="create">
@if ($products->isEmpty())
<section class="kd kosong besar"><x-ico n="kotak" s="40" /><strong>{{ __('The shop has no products for sale yet.') }}</strong><p>{{ __('Ask the shop to add products first.') }}</p></section>
@else
<form method="post" action="{{ route('my.store') }}" class="gm" data-manual>@csrf
    <input type="hidden" name="token" value="{{ old('token', Str::random(32)) }}"><input type="hidden" name="shipping" value="{{ isset($couriers[$k1]) ? number_format($couriers[$k1]['fee'] / 100, 2, '.', '') : '' }}">
    <div class="gl">
        <section class="kd">
            <div class="kh"><h2>{{ __('Products') }}</h2></div>
            @if ($products->count() > 8)<label class="cari"><x-ico n="cari" /><span class="sr">{{ __('Search products') }}</span><input type="search" data-cari-produk placeholder="{{ __('Product name or SKU') }}"></label>@endif
            <div class="produk2">
                @foreach ($products as $p)@php($r = \App\Support\Commission::rate($s, $p, $team))
                <div class="pr" data-produk data-tangga="{{ \App\Support\PriceDesk::json($harga[$p->id]) }}" @if ($r->com_kind === 'unit') data-seunit="{{ $r->com_value }}" @else data-peratus="{{ $r->com_value }}" @endif data-nama="{{ trim($p->name.' '.$p->variant) }}" data-kata="{{ Str::lower("$p->name $p->variant $p->sku") }}"><x-pic :p="$p" s="48" /><div><strong>{{ $p->name }}</strong><span class="kelabu">{{ $p->variant }}</span><span class="hrg-g"><x-harga :steps="$harga[$p->id]" :p="$p" /></span>@if ($p->level() !== 'ok')<span class="st s-{{ $p->level() }}">{{ $p->levelName() }}</span>@endif</div>
                    <div class="bil"><button type="button" class="bt x" data-kurang aria-label="{{ __('Less :p', ['p' => $p->name]) }}"><x-ico n="tolak" /></button><input type="number" name="qty[{{ $p->id }}]" min="0" max="9999" inputmode="numeric" value="{{ (int) (old('qty')[$p->id] ?? 0) }}" aria-label="{{ __('Quantity of :p', ['p' => trim($p->name.' '.$p->variant)]) }}"><button type="button" class="bt l" data-lebih aria-label="{{ __('More :p', ['p' => $p->name]) }}"><x-ico n="tambah" /></button></div></div>
                @endforeach
            </div>
            <p class="kosong" data-tiada-produk hidden>{{ __('No products match.') }}</p>
        </section>
        <section class="kd"><h2>{{ __('Buyer') }}</h2><div class="medan2"><x-alamat /></div></section>
        <section class="kd"><h2>{{ __('Where did the order come from?') }}</h2>
            <div class="sumber">@foreach ($channels as $k => $ch)<label><input type="radio" name="channel" value="{{ $k }}" @checked(old('channel', 'whatsapp') === $k)><x-tanda :c="$ch" /><span>{{ $ch['name'] }}</span></label>@endforeach</div></section>
        <section class="kd">
            <h2>{{ __('Courier') }}</h2>
            <div class="kurier">@if ($auto)<label class="au-p" data-auto="{{ route('my.courier') }}"><input type="radio" name="courier" value="auto" @checked($k1 === 'auto')><i class="ikon-b"><x-ico n="main" s="20" /></i><span><strong>{{ __('The shop chooses') }}</strong><small data-auto-n>{{ __('Shown here once the order is filled in') }}</small></span><b data-auto-rm></b></label>@endif @foreach ($couriers as $k => $x)<label><input type="radio" name="courier" value="{{ $k }}" data-caj="{{ $x['fee'] }}" @checked($k1 === $k)><strong>{{ __($x['name']) }}</strong><x-tanda :c="$x" /><b>{{ rm($x['fee']) }}</b></label>@endforeach</div>
        </section>
        <section class="kd"><label class="md">{{ __('Note for the packer') }}<textarea name="note" rows="2" maxlength="500">{{ old('note') }}</textarea></label></section>
    </div>
    <section class="kd ringkas">
        <h2>{{ __('Order summary') }}</h2>
        <div class="troli" data-troli><p class="kelabu">{{ __('Choose products first.') }}</p></div>
        <div class="jumlah">
            <div class="du"><span>{{ __('Products') }}</span><span data-sub>RM0.00</span></div>
            <div class="du"><span>{{ __('Shipping') }}</span><span data-pos>RM0.00</span></div>
            @if ($kod)<x-kod :url="route('my.code')" />@endif
            <div class="du besar"><strong>{{ __('Total') }}</strong><strong data-total>RM0.00</strong></div>
        </div>
        <div class="du kom-e"><span><x-ico n="komisen" s="18" />{{ __('Your commission') }}</span><strong data-kom>RM0.00</strong></div>
        <h3>{{ __('Payment') }}</h3>
        <div class="bayar">
            @foreach ([['cod', 'duit', 'b', __('COD'), __('Pay on delivery')], ['bank', 'bank', 'c', __('Bank transfer'), __('The shop checks the money first')], ...($gerbang ? [['online', 'kad', 'a', __('Online payment'), __('Send the buyer a payment link')]] : [])] as [$v, $i, $w, $t, $h])
            <label><input type="radio" name="pay" value="{{ $v }}" @checked(old('pay', 'cod') === $v)><i class="k{{ $w }}"><x-ico :n="$i" s="22" /></i><span><strong>{{ $t }}</strong><small>{{ $h }}</small></span><em><x-ico n="ok" s="14" w="3" /></em></label>
            @endforeach
        </div>
        <x-beritahu :plan="$plan" />
        <button class="bt h besar"><x-ico n="hantar" />{{ __('Send to the shop') }}</button>
    </section>
</form>
@endif
</x-layout>
