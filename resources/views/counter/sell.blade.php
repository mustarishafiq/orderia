@php
    $lama = ['qty' => old('qty', []), 'discount' => old('discount_text', ''), 'coupon' => old('coupon', '')];
    $isi = $sold && $sold->canCall() ? \App\Support\TillDesk::text($sold, $team) : null;
@endphp
<x-layout :title="__('Counter')" at="counter">
@if ($products->isEmpty())
<section class="kd kosong besar"><x-ico n="kotak" s="40" /><strong>{{ __('No products to sell yet.') }}</strong><p>{{ __('Add a product first, then come back here.') }}</p>@can('admin')<a class="bt h" href="{{ route('products') }}#p-baru"><x-ico n="tambah" />{{ __('Add product') }}</a>@endcan</section>
@else
@unless ($s->created_at->isToday())<p class="nota-kos kn-nota"><x-ico n="jam" s="18" /><span>{{ __('This shift has been open since :t. Close it and count the till before you start a new day.', ['t' => bila($s->created_at)]) }}</span></p>@endunless
<form method="post" action="{{ route('counter.sell', $s) }}" class="kn" data-kaunter="{{ $s->id }}" data-lama="{{ json_encode($lama) }}" @if ($sold) data-baru @endif>@csrf
    <input type="hidden" name="token" value="{{ old('token') && $errors->any() ? old('token') : Str::random(32) }}"><input type="hidden" name="discount" value="0"><input type="hidden" name="expected" value="0">
    <section class="kd kn-p">
        <div class="kn-s"><i class="ikon-g"><x-ico n="kaunter" s="20" /></i><div><strong>{{ $many ? $s->warehouse->name : __('Counter open') }}</strong><span class="kelabu">{{ __('Since :t', ['t' => $s->created_at->isToday() ? $s->created_at->format('H:i') : bila($s->created_at)]) }}</span></div>@if ($many)<a class="bt kotak" href="{{ route('counter', ['choose' => 1]) }}" aria-label="{{ __('Change counter') }}" title="{{ __('Change counter') }}"><x-ico n="pindah" /></a>@endif<a class="bt" href="{{ route('counter.shift', $s) }}"><x-ico n="duit" />{{ __('Till') }}</a></div>
        <x-imbas :label="__('Scan or search products')" :hint="__('Scan a barcode or type a name')" name="find" />
        <p class="imb-t tak" data-kata role="status" hidden></p>
        <div class="kn-g" data-kedai>
            @foreach ($products as $p)
            @php($ada = max(0, $p->freeAt($s->warehouse_id)))
            <button type="button" class="kn-k" data-id="{{ $p->id }}" data-tangga="{{ \App\Support\PriceDesk::json($harga[$p->id]) }}" data-ada="{{ $ada }}" data-nama="{{ trim($p->name.' '.$p->variant) }}" data-kod2="{{ json_encode($p->codes()) }}" data-kata2="{{ Str::lower("$p->name $p->variant $p->sku $p->barcode") }}" @disabled(! $ada)>
                <span class="kn-f"><x-pic :p="$p" s="120" /><em data-n hidden></em></span>
                <strong>{{ $p->name }}</strong><small>{{ $p->variant }}</small>
                <span class="kn-h"><span class="hrg-g"><x-harga :steps="$harga[$p->id]" :p="$p" short /></span><small @class(['turun' => $p->level() !== 'ok' || ! $ada])>{{ $ada ? __(':n left', ['n' => number_format($ada)]) : __('Out of stock') }}</small></span>
            </button>
            @endforeach
        </div>
        <p class="kosong" data-tiada hidden><x-ico n="cari" s="32" /><strong>{{ __('No products match.') }}</strong></p>
    </section>
    <section class="kd kn-t" id="troli">
        <div class="kn-a"><h2>{{ __('Cart') }}</h2>
            <button type="button" class="bt kotak" data-simpan aria-label="{{ __('Hold this sale') }}" title="{{ __('Hold this sale') }}"><x-ico n="jeda" /></button><button type="button" class="bt x kotak" data-kosongkan aria-label="{{ __('Empty the cart') }}" title="{{ __('Empty the cart') }}"><x-ico n="silang" /></button><button type="button" class="bulat kn-x" data-troli-tutup aria-label="{{ __('Close') }}"><x-ico n="bawah" /></button></div>
        <div class="kn-tg" data-tahan hidden></div>
        <div class="kn-b" data-baris></div>
        <div class="kosong" data-kosong><x-ico n="troli" s="36" /><strong>{{ __('The cart is empty') }}</strong><p>{{ __('Scan a product or press its picture.') }}</p></div>
        <div class="jumlah" data-jumlah>
            <div class="du"><span>{{ __('Products') }}</span><span data-sub>RM0.00</span></div>
            <label class="du"><span>{{ __('Discount') }} <small class="kelabu">{{ __('RM or %') }}</small></span><input name="discount_text" inputmode="decimal" autocomplete="off" maxlength="9" placeholder="0.00" value="{{ $lama['discount'] }}"></label>
            @if ($kod)<x-kod :url="route('orders.code')" />@endif
            <div class="du besar"><strong>{{ __('Total') }}</strong><strong data-total>RM0.00</strong></div>
        </div>
        <button type="button" class="bt h besar" data-bayar disabled><x-ico n="duit" />{{ __('Take payment') }}</button>
    </section>
    <button type="button" class="kn-bar" data-troli-buka hidden><x-ico n="troli" s="22" /><span data-bil></span><strong data-total></strong><x-ico n="atas" /></button>
    <x-panel id="p-bayar" :title="__('Take payment')">
        <div class="kn-r"><span>{{ __('Total to pay') }}<small data-bundar hidden></small></span><b data-perlu>RM0.00</b></div>
        <div class="kn-c">@foreach (\App\Support\TillDesk::payNames() as $k => $n)<label><input type="radio" name="pay_by" value="{{ $k }}" @checked(old('pay_by', 'cash') === $k)><i class="k{{ \App\Support\TillDesk::PAY[$k][1] }}"><x-ico :n="\App\Support\TillDesk::PAY[$k][0]" s="22" /></i><span>{{ $n }}</span></label>@endforeach</div>
        <div data-tunai>
            <label class="md">{{ __('Cash received (RM)') }}<input name="tendered" class="kn-w" inputmode="decimal" pattern="[0-9]+(\.[0-9]{1,2})?" autocomplete="off" value="{{ old('tendered') }}"></label>
            <div class="kn-q" data-cepat></div>
            <div class="kn-r baki2" data-baki><span>{{ __('Change given') }}</span><b>RM0.00</b></div>
        </div>
        <label class="md" data-rujuk hidden><span>{{ __('Reference') }} <small>{{ __('(optional)') }}</small></span><input name="pay_ref" maxlength="60" autocomplete="off" value="{{ old('pay_ref') }}"></label>
        <details class="kn-d" @if (old('phone') || old('name')) open @endif><summary><x-ico n="orang" />{{ __('Customer') }} <small class="kelabu">{{ __('(optional)') }}</small><x-ico n="bawah" s="17" /></summary>
            <div class="medan2" data-cari-pelanggan="{{ route('customers.find') }}"><label class="md">{{ __('Phone') }}<input name="phone" type="tel" maxlength="20" inputmode="tel" autocomplete="off" value="{{ nomborTelefon(old('phone')) }}"></label><label class="md">{{ __('Name') }}<input name="name" maxlength="100" autocomplete="off" value="{{ old('name') }}"></label></div><x-mata-guna /></details>
        <div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="kiri" />{{ __('Back') }}</button><button class="bt h" data-siap><x-ico n="ok" />{{ __('Complete sale') }}</button></div>
    </x-panel>
</form>
@if ($sold)
<x-panel id="p-siap" :title="__('Sale #:n done', ['n' => $sold->number])">
    <div class="kn-z" data-buka-terus><i><x-ico n="ok" s="30" w="2.4" /></i>
        @if ($sold->change() > 0)<span>{{ __('Give change') }}</span><b>{{ rm($sold->change()) }}</b><p class="kelabu">{{ __(':a received for :b', ['a' => rm($sold->tendered), 'b' => rm($sold->due())]) }}</p>
        @else<span>{{ $sold->payName() }}</span><b>{{ rm($sold->due()) }}</b><p class="kelabu">{{ __('Paid in full') }}</p>@endif</div>
    <div class="kn-y"><a class="bt" href="{{ route('counter.receipt', $sold) }}" target="_blank" data-resit><x-ico n="cetak" />{{ __('Print receipt') }}</a>@if ($isi)<a class="bt" href="https://wa.me/{{ $sold->phone }}?text={{ rawurlencode($isi) }}" target="_blank" rel="noopener"><x-ico n="wa" />WhatsApp</a>@endif<button type="button" class="bt h besar" data-tutup autofocus><x-ico n="tambah" />{{ __('New sale') }}</button></div>
</x-panel>
@endif
@endif
</x-layout>
