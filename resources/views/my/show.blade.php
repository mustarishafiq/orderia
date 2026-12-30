@php
    use App\Models\Order;
    $langkah = ['new' => ['order', __('New'), $o->created_at], 'processing' => ['kotak', __('Processing'), $o->processed_at], 'ready' => ['cetak', __('Packed'), $o->packed_at], 'shipped' => ['lori', __('Shipped'), $o->shipped_at], 'done' => ['ok', __('Delivered'), $o->done_at]];
    $ke = array_search($o->status, array_keys($langkah), true);
    $s = $o->shipment;
    // Selepas kedai mula memproses, hanya kedai yang boleh menukar order ni.
    $ubah = $o->status === 'new' && ! $s && ! $o->fromMarket();
    $url = $s?->awb && $s->track_url ? $s->track_url : null;
    $mesej = __("Hi :name, your order #:n from :shop is :total. Thank you!", ['name' => $o->name, 'n' => $o->number, 'shop' => $team->name, 'total' => rm($o->total)]).($o->tracking ? ' '.__('Tracking: :t (:c)', ['t' => $o->tracking, 'c' => __($o->courierInfo()['name'])]) : '');
    [$ks, $kw] = \App\Support\Commission::state($o);
@endphp
<x-layout :title="__('Order #:n', ['n' => $o->number])" at="orders" :back="route('my.orders')">
@if ($o->hold)
<section class="kd perlu"><i><x-ico :n="['address' => 'pin', 'stock' => 'stok', 'unpaid' => 'bank', 'link' => 'sambung'][$o->hold]" s="22" /></i>
    <div><strong>{{ Order::holdNames()[$o->hold] }}</strong><p>{{ ['address' => __('The shop cannot send it until the address is complete.'), 'stock' => __('The shop will send it once stock arrives.'), 'unpaid' => __('Send the receipt to the shop. The order moves on once the shop confirms the money.'), 'link' => __('The shop is sorting this out.')][$o->hold] }}</p></div>
    @if ($o->hold === 'address' && $ubah)<button class="bt h" data-buka="p-ubah"><x-ico n="pin" />{{ __('Complete address') }}</button>
    @elseif ($o->hold === 'unpaid' && $team->phone)<a class="bt h" href="https://wa.me/{{ $team->phone }}?text={{ rawurlencode(__('Hi, this is the receipt for order #:n.', ['n' => $o->number])) }}" target="_blank" rel="noopener"><x-ico n="wa" />{{ __('Send receipt') }}</a>@endif</section>
@endif
<section class="kd">
    @if ($o->status === 'cancelled')<div class="batal"><x-ico n="silang" /><strong>{{ __('Cancelled') }}</strong><span class="kelabu">{{ bila($o->cancelled_at) }}</span></div>
    @elseif ($o->status === 'returned')<div class="batal"><x-ico n="pulang" /><strong>{{ __('Returned') }}</strong><span class="kelabu">{{ bila($o->returned_at) }}</span></div>
    @else<ol class="langkah">@foreach ($langkah as $k => [$i, $n, $t])<li @class(['dah' => $loop->index <= $ke, 'kini' => $loop->index === $ke]) @if ($loop->index === $ke) aria-current="step" @endif><i><x-ico :n="$i" /></i><strong>{{ $n }}</strong><small>{{ $loop->index <= $ke && $t ? bila($t) : '' }}</small></li>@endforeach</ol>@endif
    <div class="tindak">
        @if ($o->canCall())<a class="bt" href="https://wa.me/{{ $o->phone }}?text={{ rawurlencode($mesej) }}" target="_blank" rel="noopener"><x-ico n="wa" />WhatsApp</a>@endif
        @if ($team->phone)<a class="bt" href="https://wa.me/{{ $team->phone }}?text={{ rawurlencode(__('Hi, I want to ask about order #:n.', ['n' => $o->number])) }}" target="_blank" rel="noopener"><x-ico n="kedai" />{{ __('Ask the shop') }}</a>@endif
        @if ($ubah)<button class="bt" data-buka="p-ubah"><x-ico n="ubah" />{{ __('Edit') }}</button>@if (! $o->paid_at)<button class="bt x" data-buka="p-batal"><x-ico n="silang" />{{ __('Cancel order') }}</button>@endif @endif
    </div>
</section>
<div class="g2">
    <div class="gl">
        <section class="kd"><h2>{{ __('Products') }}</h2>
            <div class="baris">@foreach ($o->items as $i)<div class="pr"><x-pic :p="$i->product" :name="$i->name" s="52" /><div><strong>{{ $i->name }}</strong><span class="kelabu">{{ $i->variant ?: $i->sku }}</span>@if ($t = $i->contents())<span class="kelabu isi-t"><x-ico n="set" s="15" />{{ $t }}</span>@endif</div><span class="kali">{{ $i->qty }} x {{ rm($i->price) }}@if ($i->was)<small title="{{ $i->why === 'tier' ? __('Wholesale price') : __('Promotion price') }}"><s>{{ rm($i->was) }}</s> {{ $i->why === 'tier' ? __('Wholesale') : __('Promotion') }}</small>@endif</span><strong>{{ rm($i->qty * $i->price) }}</strong></div>@endforeach</div>
            <div class="jumlah"><div class="du"><span>{{ __('Products') }}</span><span>{{ rm($o->subtotal) }}</span></div><div class="du"><span>{{ __('Shipping') }}</span><span>{{ rm($o->shipping) }}</span></div><x-potong :o="$o" /><div class="du besar"><strong>{{ __('Total') }}</strong><strong>{{ rm($o->total) }}</strong></div></div>
        </section>
        <section class="kd"><h2>{{ __('Buyer') }}</h2>
            <dl class="butir"><dt>{{ __('Name') }}</dt><dd>{{ $o->name }}</dd><dt>{{ __('Phone') }}</dt><dd>@if ($o->canCall())<a class="ln" href="tel:+{{ $o->phone }}">{{ nomborTelefon($o->phone) }}</a>@else{{ $o->phone ?: __('Hidden by the marketplace') }}@endif</dd>@if ($o->email)<dt>{{ __('Email') }}</dt><dd>{{ $o->email }}</dd>@endif<dt>{{ __('Address') }}</dt><dd>{{ $o->fullAddress() ?: __('Not filled in yet') }}</dd>@if ($o->note)<dt>{{ __('Note') }}</dt><dd class="catat">{{ $o->note }}</dd>@endif</dl>
        </section>
    </div>
    <div class="gl">
        <section class="kd"><h2>{{ __('Your commission') }}</h2><div class="du"><span class="st {{ $kw }}">{{ $ks }}</span><strong class="besar-n">{{ rm($o->commissionNow()) }}</strong></div></section>
        <section class="kd"><h2>{{ __('Courier') }}</h2>
            <div class="du"><span class="nk"><x-tanda :c="$o->courierInfo()" s="34" /><strong>{{ __($o->courierInfo()['name']) }}</strong></span></div>
            <dl class="butir jarak-a"><dt>{{ __('Tracking') }}</dt><dd>{{ $o->tracking ?: ($s?->awb ?: __('Not given yet')) }}</dd></dl>
            @if ($url || $o->tracking)<div class="tindak">@if ($o->tracking)<button type="button" class="bt" data-salin="{{ $o->tracking }}"><x-ico n="salin" /><span>{{ __('Copy') }}</span></button>@endif @if ($url)<a class="bt" href="{{ $url }}" target="_blank" rel="noopener"><x-ico n="lori" />{{ __('Track parcel') }}</a>@endif</div>@endif
        </section>
        <section class="kd"><h2>{{ __('Payment') }}</h2><div class="du"><span>{{ Order::payNames()[$o->pay] }}</span><span class="st b-{{ $o->paid_at ? 'ok' : ($o->pay === 'cod' ? 'cod' : 'low') }}">{{ $o->paid_at ? __('Paid') : ($o->pay === 'cod' ? __('Collect :rm', ['rm' => rm($o->total)]) : __('Not paid')) }}</span></div><x-bayaran :o="$o" :l="$gerbang" ejen /></section>
    </div>
</div>
@if ($ubah)
<x-panel id="p-ubah" :title="__('Edit order')" wide><form method="post" action="{{ route('my.update', $o) }}">@csrf @method('put')
    <div class="medan2"><x-alamat :c="$o" /><label class="md pj">{{ __('Note for the packer') }}<textarea name="note" rows="2" maxlength="500">{{ old('note', $o->note) }}</textarea></label></div>
    <div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="silang" />{{ __('Close') }}</button><button class="bt h"><x-ico n="ok" />{{ __('Save') }}</button></div></form></x-panel>
@if (! $o->paid_at)<x-panel id="p-batal" :title="__('Cancel order #:n?', ['n' => $o->number])"><form method="post" action="{{ route('my.cancel', $o) }}">@csrf<p>{{ __('The shop will not send this order. This cannot be undone.') }}</p><label class="md"><span>{{ __('Reason') }} <small>{{ __('(optional)') }}</small></span><input name="why" maxlength="300"></label>
    <div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="kiri" />{{ __('Keep order') }}</button><button class="bt m"><x-ico n="silang" />{{ __('Cancel order') }}</button></div></form></x-panel>@endif
@endif
</x-layout>
