@php($pilih = old('channel', 'whatsapp'))
@php($k1 = old('courier', $auto ? 'auto' : array_key_first($couriers)))
<x-layout :title="__('Manual order')" at="create">
@if ($products->isEmpty())
<section class="kd kosong besar"><x-ico n="kotak" s="40" /><strong>{{ __('No products to sell yet.') }}</strong><p>{{ __('Add a product first, then come back here.') }}</p>@can('admin')<a class="bt h" href="{{ route('products') }}#p-baru"><x-ico n="tambah" />{{ __('Add product') }}</a>@endcan</section>
@else
<form method="post" action="{{ route('orders.store') }}" class="gm" data-manual data-cari-pelanggan="{{ route('customers.find') }}">@csrf
    <input type="hidden" name="token" value="{{ old('token', Str::random(32)) }}">
    @if ($chat ?? old('chat'))<input type="hidden" name="chat" value="{{ $chat ?? old('chat') }}">@endif
    <div class="gl">
        <section class="kd">
            <div class="kh"><h2>{{ __('Where did the order come from?') }}</h2><a class="bt" href="{{ route('import') }}"><x-ico n="naik" /><span>{{ __('Import') }}</span></a></div>
            <div class="sumber">@foreach ($channels as $k => $ch)<label><input type="radio" name="channel" value="{{ $k }}" @checked($pilih === $k)><x-tanda :c="$ch" /><span>{{ $ch['name'] }}</span></label>@endforeach</div>
            <x-penjual :all="$sellers" :now="$me" class="jarak-a" />
        </section>
        <section class="kd"><div class="kh"><h2>{{ __('Customer') }}</h2><span class="kelabu" data-kenal hidden><x-ico n="ok" s="16" />{{ __('Returning customer, address filled in') }}</span></div><div class="medan2"><x-alamat :c="$c" /></div><x-mata-guna /></section>
        <section class="kd">
            <div class="kh"><h2>{{ __('Products') }}</h2></div>
            @if ($products->count() > 8)<label class="cari"><x-ico n="cari" /><span class="sr">{{ __('Search products') }}</span><input type="search" data-cari-produk placeholder="{{ __('Product name or SKU') }}"></label>@endif
            <div class="produk2">
                @foreach ($products as $p)
                <div class="pr" data-produk data-tangga="{{ \App\Support\PriceDesk::json($harga[$p->id]) }}" data-nama="{{ trim($p->name.' '.$p->variant) }}" data-kata="{{ Str::lower("$p->name $p->variant $p->sku") }}"><x-pic :p="$p" s="48" /><div><strong>{{ $p->name }}</strong><span class="kelabu">{{ $p->variant }}</span><span class="hrg-g"><x-harga :steps="$harga[$p->id]" :p="$p" /></span>@if ($p->level() !== 'ok')<span class="st s-{{ $p->level() }}">{{ $p->free() > 0 ? __(':n left', ['n' => number_format($p->free())]) : __('Out of stock') }}</span>@endif</div>
                    <div class="bil"><button type="button" class="bt x" data-kurang aria-label="{{ __('Less :p', ['p' => $p->name]) }}"><x-ico n="tolak" /></button><input type="number" name="qty[{{ $p->id }}]" min="0" max="9999" inputmode="numeric" value="{{ (int) (old('qty')[$p->id] ?? 0) }}" aria-label="{{ __('Quantity of :p', ['p' => trim($p->name.' '.$p->variant)]) }}"><button type="button" class="bt l" data-lebih aria-label="{{ __('More :p', ['p' => $p->name]) }}"><x-ico n="tambah" /></button></div></div>
                @endforeach
            </div>
            <p class="kosong" data-tiada-produk hidden>{{ __('No products match.') }}</p>
        </section>
        <section class="kd">
            <h2>{{ __('Courier') }}</h2>
            <div class="kurier">@if ($auto)<label class="au-p" data-auto="{{ route('orders.courier') }}"><input type="radio" name="courier" value="auto" @checked($k1 === 'auto')><i class="ikon-b"><x-ico n="main" s="20" /></i><span><strong>{{ __('Orderia chooses') }}</strong><small data-auto-n>{{ __('Following your rules, once the order is filled in') }}</small></span><b data-auto-rm></b></label>@endif @foreach ($couriers as $k => $x)<label><input type="radio" name="courier" value="{{ $k }}" data-caj="{{ $x['fee'] }}" @checked($k1 === $k)><strong>{{ __($x['name']) }}</strong><x-tanda :c="$x" /><b>{{ rm($x['fee']) }}</b></label>@endforeach</div>
        </section>
        @if ($gudang->isNotEmpty())<section class="kd"><x-gudang :all="$gudang" :any="__('Choose for me')" :label="__('Send from')" /></section>@endif
        <section class="kd"><label class="md">{{ __('Note for the packer') }}<textarea name="note" rows="2" maxlength="500">{{ old('note') }}</textarea></label></section>
    </div>
    <section class="kd ringkas">
        <h2>{{ __('Order summary') }}</h2>
        <div class="troli" data-troli><p class="kelabu">{{ __('Choose products first.') }}</p></div>
        <div class="jumlah">
            <div class="du"><span>{{ __('Products') }}</span><span data-sub>RM0.00</span></div>
            <label class="du"><span>{{ __('Shipping (RM)') }}</span><input name="shipping" inputmode="decimal" pattern="[0-9]+(\.[0-9]{1,2})?" value="{{ old('shipping', isset($couriers[$k1]) ? number_format($couriers[$k1]['fee'] / 100, 2, '.', '') : '') }}"></label>
            <label class="du"><span>{{ __('Discount (RM)') }}</span><input name="discount" inputmode="decimal" pattern="[0-9]+(\.[0-9]{1,2})?" value="{{ old('discount', '0.00') }}"></label>
            @if ($kod)<x-kod :url="route('orders.code')" />@endif
            <div class="du besar"><strong>{{ __('Total') }}</strong><strong data-total>RM0.00</strong></div>
        </div>
        <h3>{{ __('Payment') }}</h3>
        <div class="bayar">
            @foreach ([['cod', 'duit', 'b', __('COD'), __('Pay on delivery')], ['bank', 'bank', 'c', __('Bank transfer'), __('Check the receipt first')], ['paid', 'ok', 'a', __('Already paid'), __('Cash, QR or e-wallet')], ...($gerbang ? [['online', 'kad', 'c', __('Online payment'), __('Send the buyer a payment link')]] : [])] as [$v, $i, $w, $n, $t])
            <label><input type="radio" name="pay" value="{{ $v }}" @checked(old('pay', 'cod') === $v)><i class="k{{ $w }}"><x-ico :n="$i" s="22" /></i><span><strong>{{ $n }}</strong><small>{{ $t }}</small></span><em><x-ico n="ok" s="14" w="3" /></em></label>
            @endforeach
        </div>
        <x-beritahu :plan="$plan" />
        <button class="bt h besar"><x-ico n="ok" />{{ __('Save order') }}</button>
    </section>
</form>
@endif
</x-layout>
