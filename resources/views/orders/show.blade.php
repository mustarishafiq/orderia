@php
    use App\Models\Order;
    $langkah = ['new' => ['order', __('New'), $o->created_at], 'processing' => ['kotak', __('Processing'), $o->processed_at], 'ready' => ['cetak', __('Packed'), $o->packed_at], 'shipped' => ['lori', __('Shipped'), $o->shipped_at], 'done' => ['ok', __('Delivered'), $o->done_at]];
    $ke = array_search($o->status, array_keys($langkah), true);
    $gerak = ['new' => ['main', __('Process order')], 'processing' => ['kotak', __('Mark as packed')], 'ready' => ['lori', __('Hand to courier')], 'shipped' => ['ok', __('Mark as delivered')]][$o->status] ?? null;
    $mesej = __("Hi :name, your order #:n from :shop is :total. Thank you!", ['name' => $o->name, 'n' => $o->number, 'shop' => auth()->user()->team->name, 'total' => rm($o->total)]).($o->tracking ? ' '.__('Tracking: :t (:c)', ['t' => $o->tracking, 'c' => __($o->courierInfo()['name'])]) : '');
@endphp
<x-layout :title="__('Order #:n', ['n' => $o->number])" at="orders" :tab="$o->hold ? 'hold' : $o->status" :back="route('orders', ['tab' => $o->hold ? 'hold' : $o->status])">
@if ($o->hold)
<section class="kd perlu">
    <i><x-ico :n="['address' => 'pin', 'stock' => 'stok', 'unpaid' => 'bank'][$o->hold]" s="22" /></i>
    <div><strong>{{ Order::holdNames()[$o->hold] }}</strong><p>{{ ['address' => __('Add the address, postcode and city before this order can be processed.'), 'stock' => __('This order will be ready by itself once stock is added.'), 'unpaid' => __('Check that the money is in your bank account, then confirm it.')][$o->hold] }}</p></div>
    @can('sales')
    @if ($o->hold === 'address')<button class="bt h" data-buka="p-ubah"><x-ico n="pin" />{{ __('Complete address') }}</button>
    @elseif ($o->hold === 'unpaid')<form method="post" action="{{ route('orders.paid', $o) }}">@csrf<button class="bt h"><x-ico n="ok" />{{ __('Confirm payment') }}</button></form>@endif
    @endcan
    @if ($o->hold === 'stock')<a class="bt h" href="{{ route('stock', ['search' => $o->items->count() === 1 ? $o->items[0]->sku : null]) }}"><x-ico n="stok" />{{ __('View stock') }}</a>@endif
</section>
@endif
<section class="kd">
    @if ($o->status === 'cancelled')
    <div class="batal"><x-ico n="silang" /><strong>{{ __('Cancelled') }}</strong><span class="kelabu">{{ bila($o->cancelled_at) }}</span></div>
    @elseif ($o->status === 'returned')
    <div class="batal"><x-ico n="pulang" /><strong>{{ __('Returned') }}</strong><span class="kelabu">{{ bila($o->returned_at) }}</span></div>
    @else
    <ol class="langkah">@foreach ($langkah as $k => [$i, $n, $t])<li @class(['dah' => $loop->index <= $ke, 'kini' => $loop->index === $ke]) @if ($loop->index === $ke) aria-current="step" @endif><i><x-ico :n="$i" /></i><strong>{{ $n }}</strong><small>{{ $loop->index <= $ke && $t ? bila($t) : '' }}</small></li>@endforeach</ol>
    @endif
    <div class="tindak">
        @if ($gerak && ! $o->hold)<form method="post" action="{{ route('orders.move') }}">@csrf<input type="hidden" name="from" value="{{ $o->status }}"><button class="bt h" name="one" value="{{ $o->id }}"><x-ico :n="$gerak[0]" />{{ $gerak[1] }}</button></form>@endif
        @if ($o->canReturn())<a class="bt" href="{{ route('returns.create', $o) }}"><x-ico n="pulang" />{{ __('Return') }}</a>@endif
        @if (! in_array($o->status, Order::VOID))<a class="bt" href="{{ route('orders.labels', ['one' => $o->id]) }}" target="_blank"><x-ico n="cetak" />{{ __('Print label') }}</a>@endif
        <a class="bt" href="https://wa.me/{{ $o->phone }}?text={{ rawurlencode($mesej) }}" target="_blank" rel="noopener"><x-ico n="wa" />WhatsApp</a>
        @can('sales')@if ($o->isOpen())<button class="bt" data-buka="p-ubah"><x-ico n="ubah" />{{ __('Edit') }}</button><button class="bt x" data-buka="p-batal"><x-ico n="silang" />{{ __('Cancel order') }}</button>@endif @endcan
    </div>
</section>
<div class="g2">
    <div class="gl">
        <section class="kd"><h2>{{ __('Products') }}</h2>
            <div class="baris">@foreach ($o->items as $i)<div class="pr"><x-pic :p="$i->product" :name="$i->name" s="52" /><div><strong>{{ $i->name }}</strong><span class="kelabu">{{ $i->variant ? $i->variant.', ' : '' }}{{ $i->sku }}</span></div><span class="kali">{{ $i->qty }} x {{ rm($i->price) }}</span><strong>{{ rm($i->qty * $i->price) }}</strong></div>@endforeach</div>
            <div class="jumlah"><div class="du"><span>{{ __('Products') }}</span><span>{{ rm($o->subtotal) }}</span></div><div class="du"><span>{{ __('Shipping') }}</span><span>{{ rm($o->shipping) }}</span></div>@if ($o->discount)<div class="du"><span>{{ __('Discount') }}</span><span>{{ rm(-$o->discount) }}</span></div>@endif<div class="du besar"><strong>{{ __('Total') }}</strong><strong>{{ rm($o->total) }}</strong></div></div>
        </section>
        <section class="kd"><h2>{{ __('History') }}</h2>
            <ol class="sejarah">@foreach ($o->events as $e)<li><i></i><div><strong>{{ $e->text() }}</strong>@if ($e->note)<p>{{ $e->note }}</p>@endif<span class="kelabu">{{ $e->user?->name ?? __('Orderia') }}, {{ bila($e->created_at) }}</span></div></li>@endforeach</ol>
        </section>
    </div>
    <div class="gl">
        @if ($o->returns->isNotEmpty())
        <section class="kd"><h2>{{ __('Returns') }}</h2><div class="baris">@foreach ($o->returns as $r)<a class="pr" href="{{ route('returns.show', $r) }}"><i class="ikon-r r-{{ $r->reason }}"><x-ico :n="$r::REASONS[$r->reason]" /></i><div><strong>{{ $r->reasonName() }}</strong><span class="kelabu">{{ bila($r->created_at) }}@if ($r->refund), {{ rm($r->refund) }}@endif</span></div><span class="st r-{{ $r->status }}">{{ $r->statusName() }}</span></a>@endforeach</div></section>
        @endif
        <section class="kd"><h2>{{ __('Receiver') }}</h2>
            <dl class="butir"><dt>{{ __('Name') }}</dt><dd>@if ($o->customer && Gate::check('sales'))<a class="ln" href="{{ route('customers.show', $o->customer) }}">{{ $o->name }}</a>@else{{ $o->name }}@endif</dd><dt>{{ __('Phone') }}</dt><dd><a class="ln" href="tel:+{{ $o->phone }}">{{ nomborTelefon($o->phone) }}</a></dd><dt>{{ __('Address') }}</dt><dd>{{ $o->fullAddress() ?: __('Not filled in yet') }}</dd>@if ($o->note)<dt>{{ __('Note') }}</dt><dd class="catat">{{ $o->note }}</dd>@endif</dl>
        </section>
        <section class="kd"><h2>{{ __('Payment') }}</h2>
            <div class="du"><span>{{ $o->pay === 'paid' && $o->paid_at ? bila($o->paid_at) : Order::payNames()[$o->pay] }}</span><span class="st b-{{ $o->paid_at ? 'ok' : ($o->pay === 'cod' ? 'cod' : 'low') }}">{{ $o->paid_at ? __('Paid') : ($o->pay === 'cod' ? __('Collect :rm', ['rm' => rm($o->total)]) : __('Not paid')) }}</span></div>
            @if ($o->paid_at)@if ($o->pay !== 'paid')<p class="kelabu">{{ bila($o->paid_at) }}</p>@endif @if ($o->payout && Gate::check('sales'))<a class="ln" href="{{ route('cod.show', $o->payout) }}">{{ __('View courier payment') }}</a>@endif @elseif ($o->pay === 'cod' && in_array($o->status, ['shipped', 'done']) && Gate::check('sales'))<form method="post" action="{{ route('orders.paid', $o) }}">@csrf<button class="bt"><x-ico n="duit" />{{ __('COD money received') }}</button></form>@endif
        </section>
        <section class="kd"><h2>{{ __('Courier') }}</h2>
            <div class="du"><span class="nk"><x-tanda :c="$o->courierInfo()" s="34" /><strong>{{ __($o->courierInfo()['name']) }}</strong></span></div>
            @if (! in_array($o->status, Order::VOID))<form method="post" action="{{ route('orders.tracking', $o) }}" class="jejak">@csrf @method('put')<label class="md">{{ __('Tracking number') }}<input name="tracking" maxlength="60" autocapitalize="characters" autocomplete="off" value="{{ old('tracking', $o->tracking) }}"></label><button class="bt l"><x-ico n="ok" />{{ __('Save') }}</button></form>@endif
        </section>
    </div>
</div>
@can('sales')@if ($o->isOpen())
<x-panel id="p-ubah" :title="__('Edit order')" wide><form method="post" action="{{ route('orders.update', $o) }}">@csrf @method('put')
    <div class="medan2"><x-alamat :c="$o" />
        <label class="md">{{ __('Courier') }}<select name="courier">@foreach ($couriers as $k => $x)<option value="{{ $k }}" @selected(old('courier', $o->courier) === $k)>{{ __($x['name']) }}</option>@endforeach</select></label>
        <label class="md">{{ __('Tracking number') }}<input name="tracking" maxlength="60" value="{{ old('tracking', $o->tracking) }}"></label>
        <label class="md pj">{{ __('Note for the packer') }}<textarea name="note" rows="2" maxlength="500">{{ old('note', $o->note) }}</textarea></label></div>
    <div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="silang" />{{ __('Close') }}</button><button class="bt h"><x-ico n="ok" />{{ __('Save') }}</button></div></form></x-panel>
<x-panel id="p-batal" :title="__('Cancel order #:n?', ['n' => $o->number])"><form method="post" action="{{ route('orders.cancel', $o) }}">@csrf
    <p>{{ __('The products go back to being available for other orders. This cannot be undone.') }}</p>
    <label class="md"><span>{{ __('Reason') }} <small>{{ __('(optional)') }}</small></span><input name="why" maxlength="300"></label>
    <div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="kiri" />{{ __('Keep order') }}</button><button class="bt m"><x-ico n="silang" />{{ __('Cancel order') }}</button></div></form></x-panel>
@endif @endcan
</x-layout>
