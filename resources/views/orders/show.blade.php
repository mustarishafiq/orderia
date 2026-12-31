@php
    use App\Models\Order;
    $langkah = ['new' => ['order', __('New'), $o->created_at], 'processing' => ['kotak', __('Processing'), $o->processed_at], 'ready' => ['cetak', __('Packed'), $o->packed_at], 'shipped' => ['lori', __('Shipped'), $o->shipped_at], 'done' => ['ok', __('Delivered'), $o->done_at]];
    $ke = array_search($o->status, array_keys($langkah), true);
    $gerak = ['new' => ['main', __('Process order')], 'processing' => ['kotak', __('Mark as packed')], 'ready' => ['lori', __('Hand to courier')], 'shipped' => ['ok', __('Mark as delivered')]][$o->status] ?? null;
    $s = $o->shipment;
    $boleh = Gate::check('stock') && ! $s && ! $o->hold && $o->courier !== 'self' && in_array($o->status, ['new', 'processing', 'ready']);
    $mp = $o->fromMarket();
    $minta = $o->wantsCancel();
    $boleh = $boleh && ! $mp;
    $aturS = $mp && Gate::check('stock') && ! $o->hold && $o->isOpen() && in_array($o->ext_status, ['READY_TO_SHIP', 'RETRY_SHIP']);
    // Order marketplace hanya boleh diserah selepas penghantarannya diatur, dan statusnya kemudian ikut courier.
    $gerak = $mp && ($minta || ($o->status === 'ready' && ! $o->arranged_at) || $o->status === 'shipped') ? null : $gerak;
    // Order biasa dibalas melalui WhatsApp kedai, kalau ia dah disambung.
    $sembang = Gate::check('sales') && ($mp ? $o->shop?->works() && $o->shop->api()::CHAT : $o->canCall() && ! $o->market_shop_id && \App\Models\WhatsAppLink::first()?->works());
    $kd = $o->store;
    $lain = $kd?->problem ? \App\Support\StoreDesk::problems($o->channelInfo()['name'])[$kd->problem] : null;
    $gagal = $s ? null : $o->shipments->firstWhere('status', 'failed');
    $mesej = __("Hi :name, your order #:n from :shop is :total. Thank you!", ['name' => $o->name, 'n' => $o->number, 'shop' => auth()->user()->team->name, 'total' => rm($o->total)]).($o->tracking ? ' '.__('Tracking: :t (:c)', ['t' => $o->tracking, 'c' => __($o->courierInfo()['name'])]) : '');
@endphp
<x-layout :title="__('Order #:n', ['n' => $o->number])" at="orders" :tab="$o->hold ? 'hold' : $o->status" :back="route('orders', ['tab' => $o->hold ? 'hold' : $o->status])">
@if ($minta)
<section class="kd perlu"><i><x-ico n="silang" s="22" /></i><div><strong>{{ __('Buyer wants to cancel') }}</strong><p>{{ $o->events->firstWhere('kind', 'asked')?->note ?: __('Answer before you pack this order.') }}</p></div>
    @can('sales')<form method="post" action="{{ route('market.answer', $o) }}" class="dua-b">@csrf<button class="bt m" name="yes" value="1"><x-ico n="ok" />{{ __('Accept') }}</button><button class="bt" name="yes" value="0"><x-ico n="lori" />{{ __('Still send it') }}</button></form>@endcan</section>
@elseif ($lain)
<section class="kd perlu"><i><x-ico :n="['cancelled' => 'silang', 'changed' => 'ubah', 'sent' => 'lori', 'send' => 'amaran'][$kd->problem]" s="22" /></i><div><strong>{{ $lain[0] }}</strong><p>{{ $kd->error ?: $lain[1] }}</p></div>
    @can('sales')<div class="dua-b">@if ($kd->problem === 'send')<form method="post" action="{{ route('store.send', $o) }}">@csrf<button class="bt h"><x-ico n="semula" />{{ __('Send again') }}</button></form>@elseif ($kd->url())<a class="bt h" href="{{ $kd->url() }}" target="_blank" rel="noopener"><x-ico n="mata" />{{ __('Open in :m', ['m' => $o->channelInfo()['name']]) }}</a>@endif<form method="post" action="{{ route('store.done', $o) }}">@csrf<button class="bt"><x-ico n="ok" />{{ __('Checked') }}</button></form></div>@endcan</section>
@endif
@if ($o->hold && ! $minta)
<section class="kd perlu">
    <i><x-ico :n="['address' => 'pin', 'stock' => 'stok', 'unpaid' => $o->pay === 'online' ? 'kad' : 'bank', 'link' => 'sambung'][$o->hold]" s="22" /></i>
    <div><strong>{{ Order::holdNames()[$o->hold] }}</strong><p>{{ ['address' => $o->phone || ! $kd ? __('Add the address, postcode and city before this order can be processed.') : __('Add the phone number and full address before this order can be processed.'), 'stock' => $split ? __('There is enough stock in total, but no single warehouse has all of it. Move stock first.') : __('This order will be ready by itself once stock is added.'), 'unpaid' => $o->pay === 'online' && ! $mp ? __('It moves on by itself once the buyer pays online. The payment link is below.') : ($mp ? __('It moves on by itself once the buyer pays at :m.', ['m' => $o->channelInfo()['name']]) : ($kd?->money === 'AUTHORIZED' ? __('The buyer\'s card is approved. Confirming here takes the money in :m.', ['m' => $o->channelInfo()['name']]) : ($o->proof ? __('The buyer sent a receipt. Check that the money is in your bank account, then confirm it.') : __('Check that the money is in your bank account, then confirm it.')))), 'link' => __('Match the marketplace listing with a product so its stock can be set aside.')][$o->hold] }}</p></div>
    @can('sales')
    @if ($o->hold === 'address')<button class="bt h" data-buka="p-ubah"><x-ico n="pin" />{{ __('Complete address') }}</button>
    @elseif ($o->hold === 'unpaid' && ! $mp)<form method="post" action="{{ route('orders.paid', $o) }}">@csrf<button @class(['bt', 'h' => $o->pay !== 'online'])><x-ico n="ok" />{{ $o->pay === 'online' ? __('Paid another way') : __('Confirm payment') }}</button></form>@endif
    @endcan
    @if ($o->hold === 'link' && Gate::check('admin'))<a class="bt h" href="{{ route('market.listings', ['show' => 'loose', 'shop' => $o->market_shop_id]) }}"><x-ico n="sambung" />{{ __('Match product') }}</a>@endif
    @if ($o->hold === 'stock' && $split && Gate::check('stock'))<a class="bt h" href="{{ route('transfers.create') }}"><x-ico n="pindah" />{{ __('Move stock') }}</a>
    @elseif ($o->hold === 'stock')<a class="bt h" href="{{ route('stock', ['search' => $o->items->count() === 1 && ! $o->items[0]->product?->bundle ? $o->items[0]->sku : null]) }}"><x-ico n="stok" />{{ __('View stock') }}</a>@endif
</section>
@endif
<section class="kd">
    @if ($o->status === 'cancelled')
    <div class="batal"><x-ico n="silang" /><strong>{{ __('Cancelled') }}</strong><span class="kelabu">{{ bila($o->cancelled_at) }}</span></div>
    @elseif ($o->status === 'returned')
    <div class="batal"><x-ico n="pulang" /><strong>{{ __('Returned') }}</strong><span class="kelabu">{{ bila($o->returned_at) }}</span></div>
    @elseif ($o->atCounter())
    <div class="batal kn-jual"><x-ico n="kaunter" /><strong>{{ __('Sold at the counter') }}</strong><span class="kelabu">{{ bila($o->done_at) }}</span></div>
    @else
    <ol class="langkah">@foreach ($langkah as $k => [$i, $n, $t])<li @class(['dah' => $loop->index <= $ke, 'kini' => $loop->index === $ke]) @if ($loop->index === $ke) aria-current="step" @endif><i><x-ico :n="$i" /></i><strong>{{ $n }}</strong><small>{{ $loop->index <= $ke && $t ? bila($t) : '' }}</small></li>@endforeach</ol>
    @endif
    <div class="tindak">
        @if ($gerak && ! $o->hold)<form method="post" action="{{ route('orders.move') }}">@csrf<input type="hidden" name="from" value="{{ $o->status }}"><button class="bt h" name="one" value="{{ $o->id }}"><x-ico :n="$gerak[0]" />{{ $gerak[1] }}</button></form>@endif
        @if ($o->status === 'processing' && ! $minta && Gate::check('stock'))<a class="bt l" href="{{ route('pack.show', $o) }}"><x-ico n="imbas" />{{ __('Scan and pack') }}</a>@endif
        @if ($aturS)<form method="post" action="{{ route('market.pick') }}">@csrf<button @class(['bt', 'h' => ! $gerak, 'l' => $gerak]) name="one" value="{{ $o->id }}"><x-ico n="lori" /><span class="ll-b">{{ __('Arrange shipment') }}</span><span class="ll-k">{{ __('Arrange') }}</span></button></form>@endif
        @if ($sembang)<form method="post" action="{{ route('chats.open', $o) }}">@csrf<button class="bt"><x-ico n="chat" />{{ __('Chat with buyer') }}</button></form>@endif
        @if ($o->canReturn())<a class="bt" href="{{ route('returns.create', $o) }}"><x-ico n="pulang" />{{ __('Return') }}</a>@endif
        @if ($o->atCounter() && Gate::check('sales'))<a class="bt h" href="{{ route('counter.receipt', $o) }}" target="_blank" data-resit><x-ico n="cetak" />{{ __('Print receipt') }}</a>@endif
        @if (! in_array($o->status, Order::VOID) && ! $o->atCounter())<a class="bt" href="{{ route('orders.labels', ['one' => $o->id]) }}" target="_blank"><x-ico n="cetak" />{{ __('Print label') }}</a>@endif
        @if ($kedai)<button type="button" class="bt" data-salin="{{ $kedai }}" title="{{ __('The page this buyer uses to follow the order') }}"><x-ico n="salin" /><span>{{ __('Copy link') }}</span></button>@endif
        @if ($o->canCall() && ! ($sembang && ! $mp))<a class="bt" href="https://wa.me/{{ $o->phone }}?text={{ rawurlencode($mesej) }}" target="_blank" rel="noopener"><x-ico n="wa" />WhatsApp</a>@endif
        @can('sales')@if ($o->isOpen())<button class="bt" data-buka="p-ubah"><x-ico n="ubah" />{{ __('Edit') }}</button><button class="bt x" data-buka="p-batal"><x-ico n="silang" />{{ __('Cancel order') }}</button>@endif @endcan
    </div>
</section>
<div class="g2 od-g">
    <div class="gl">
        <section class="kd"><h2>{{ __('Products') }}</h2>
            <div class="baris">@foreach ($o->items as $i)<div class="pr"><x-pic :p="$i->product" :name="$i->name" s="52" /><div><strong>{{ $i->name }}</strong><span class="kelabu">{{ $i->variant ? $i->variant.', ' : '' }}{{ $i->sku }}</span>@if ($t = $i->contents())<span class="kelabu isi-t"><x-ico n="set" s="15" />{{ $t }}</span>@endif</div><span class="kali">{{ $i->qty }} x {{ rm($i->price) }}@if ($i->was)<small title="{{ $i->why === 'tier' ? __('Wholesale price') : __('Promotion price') }}"><s>{{ rm($i->was) }}</s> {{ $i->why === 'tier' ? __('Wholesale') : __('Promotion') }}</small>@endif</span><strong>{{ rm($i->qty * $i->price) }}</strong></div>@endforeach</div>
            <div class="jumlah"><div class="du"><span>{{ __('Products') }}</span><span>{{ rm($o->subtotal) }}</span></div>@unless ($o->atCounter())<div class="du"><span>{{ __('Shipping') }}</span><span>{{ rm($o->shipping) }}</span></div>@endunless <x-potong :o="$o" /><div class="du besar"><strong>{{ __('Total') }}</strong><strong>{{ rm($o->total) }}</strong></div></div>
        </section>
        @include('einvoices.kad')
        @if (! $mp && ($o->messages->isNotEmpty() || ($plan && ! $o->atCounter())))
        <section class="kd akhir"><div class="kh"><h2>{{ __('Messages to buyer') }}</h2>@unless ($o->notify)<span class="st">{{ $kd ? __('Sent by :m', ['m' => $o->channelInfo()['name']]) : __('Turned off for this order') }}</span>@endunless</div>
            @if ($o->customer?->wa_stopped_at)<p class="nota-kos"><x-ico n="wa" s="18" /><span>{{ __('This buyer asked to stop WhatsApp messages.') }}</span></p>@endif
            @forelse ($o->messages as $m)@if ($loop->first)<div class="mesej2">@endif<x-pesanan :m="$m" :names="\App\Support\Message\BuyerText::names()" inside />@if ($loop->last)</div>@endif @empty<p class="kelabu">{{ __('Nothing sent yet.') }}</p>@endforelse
        </section>
        @endif
        <section class="kd akhir"><h2>{{ __('History') }}</h2>
            <ol class="sejarah">@foreach ($o->events as $e)<li><i></i><div><strong>{{ $e->text() }}</strong>@if ($e->note)<p>{{ $e->note }}</p>@endif<span class="kelabu">{{ $e->user?->name ?? __('Orderia') }}, {{ bila($e->created_at) }}</span></div></li>@endforeach</ol>
        </section>
    </div>
    <div class="gl">
        @can('sales')@include('orders.ulasan')@endcan
        @if ($o->returns->isNotEmpty())
        <section class="kd"><h2>{{ __('Returns') }}</h2><div class="baris">@foreach ($o->returns as $r)<a class="pr" href="{{ route('returns.show', $r) }}"><i class="ikon-r r-{{ $r->reason }}"><x-ico :n="$r::REASONS[$r->reason]" /></i><div><strong>{{ $r->reasonName() }}</strong><span class="kelabu">{{ bila($r->created_at) }}@if ($r->refund), {{ rm($r->refund) }}@endif</span></div><span class="st r-{{ $r->status }}">{{ $r->statusName() }}</span></a>@endforeach</div></section>
        @endif
        <section class="kd"><h2>{{ $o->atCounter() ? __('Customer') : __('Receiver') }}</h2>
            <dl class="butir"><dt>{{ __('Name') }}</dt><dd>@if ($o->customer && Gate::check('sales'))<a class="ln" href="{{ route('customers.show', $o->customer) }}">{{ $o->name }}</a>@else{{ $o->name }}@endif</dd><dt>{{ __('Phone') }}</dt><dd>@if ($o->canCall())<a class="ln" href="tel:+{{ $o->phone }}">{{ nomborTelefon($o->phone) }}</a>@else{{ $o->phone ?: ($mp ? __('Hidden by the marketplace') : '-') }}@endif</dd>@if ($o->email)<dt>{{ __('Email') }}</dt><dd><a class="ln" href="mailto:{{ $o->email }}">{{ $o->email }}</a></dd>@endif @unless ($o->atCounter())<dt>{{ __('Address') }}</dt><dd>{{ $o->fullAddress() ?: __('Not filled in yet') }}</dd>@endunless @if ($o->note)<dt>{{ __('Note') }}</dt><dd class="catat">{{ $o->note }}</dd>@endif</dl>
        </section>
        @unless ($o->atCounter())
        <section class="kd"><h2>{{ __('Courier') }}</h2>
            <div class="du"><span class="nk"><x-tanda :c="$o->courierInfo()" s="34" /><strong>{{ __($o->courierInfo()['name']) }}</strong></span></div>
            @if ($mp)
            @php([$mt, $mw] = $o->marketStage())
            <div class="tempahan">@if ($mt)<div class="du"><span class="st {{ $mw }}">{{ $mt }}</span></div>@endif
                <dl class="butir"><dt>{{ __('Tracking') }}</dt><dd>{{ $o->tracking ?: ($o->arranged_at ? __('The courier has not given it yet') : __('Given after you arrange the shipment')) }}</dd></dl></div>
            <div class="tindak">@if ($o->hasLabel())<a class="bt l" href="{{ route('shipments.labels', ['one' => $o->id]) }}" target="_blank"><x-ico n="cetak" />{{ __('Official label') }}</a>@endif<form method="post" action="{{ route('market.refresh', $o) }}">@csrf<button class="bt"><x-ico n="semula" />{{ __('Update') }}</button></form></div>
            @elseif ($s)
            <div class="tempahan">
                <div class="du"><span class="st {{ $s->tone() }}">{{ $s->stage() }}</span><strong>{{ rm($s->price) }}</strong></div>
                @if ($s->track_text)<p>{{ $s->track_text }}<span class="kelabu">{{ bila($s->track_at) }}</span></p>@endif
                <dl class="butir"><dt>{{ __('Tracking') }}</dt><dd>@if ($s->awb && $s->track_url)<a class="ln" href="{{ $s->track_url }}" target="_blank" rel="noopener">{{ $s->awb }}</a>@else{{ $s->awb ?: __('The courier has not given it yet') }}@endif</dd><dt>{{ __('Service') }}</dt><dd>{{ $s->service }}, {{ number_format($s->grams / 1000, 2) }} kg</dd><dt>{{ __('Pickup') }}</dt><dd>{{ tarikh($s->batch->pickup_on) }}</dd>@if ($s->cod)<dt>COD</dt><dd>{{ rm($s->cod) }}</dd>@endif</dl>
            </div>
            <div class="tindak">
                @if ($s->awb && $s->label_url)<a class="bt l" href="{{ route('shipments.labels', ['one' => $o->id]) }}" target="_blank"><x-ico n="cetak" />{{ __('Courier label') }}</a>@endif
                @can('stock')
                @if ($s->status === 'pending')<a class="bt h" href="{{ route('shipments.show', $s->courier_batch_id) }}"><x-ico n="semula" />{{ __('Check booking') }}</a>
                @else<form method="post" action="{{ route('shipments.refresh') }}">@csrf<button class="bt" name="ids[]" value="{{ $s->id }}"><x-ico n="semula" />{{ __('Update') }}</button></form>
                @if ($o->isOpen())<button class="bt x" data-buka="p-nyah"><x-ico n="silang" />{{ __('Cancel booking') }}</button>@endif @endif
                @endcan
            </div>
            @else
            @if ($gagal)<p class="nota-kos"><x-ico n="amaran" s="18" /><span>{{ __('Last booking failed: :why', ['why' => $gagal->error]) }}</span></p>@endif
            @if ($boleh && $linked)<form method="post" action="{{ route('shipments.pick') }}">@csrf<button class="bt h penuh" name="one" value="{{ $o->id }}"><x-ico n="lori" />{{ __('Compare prices and book') }}</button></form>
            @elseif ($boleh && Gate::check('admin'))<p class="mu-c"><a class="ln" href="{{ route('courier') }}"><x-ico n="sambung" s="17" /> {{ __('Connect EasyParcel to book couriers here') }}</a></p>@endif
            @endif
            @if (! $mp && ! $s && ! in_array($o->status, Order::VOID))<form method="post" action="{{ route('orders.tracking', $o) }}" class="jejak">@csrf @method('put')<label class="md">{{ __('Tracking number') }}<input name="tracking" maxlength="60" autocapitalize="characters" autocomplete="off" value="{{ old('tracking', $o->tracking) }}"></label><button class="bt l"><x-ico n="ok" />{{ __('Save') }}</button></form>@endif
        </section>
        @endunless
        @if ($mp)
        <section class="kd"><h2>{{ __('Marketplace') }}</h2>
            <div class="du"><span class="nk"><x-tanda :c="$o->channelInfo()" s="34" /><strong>{{ $o->shop?->name ?? $o->channelInfo()['name'] }}</strong></span></div>
            <dl class="butir jarak-a"><dt>{{ __(':m order', ['m' => $o->channelInfo()['name']]) }}</dt><dd>{{ $o->ext }}</dd>@if ($o->ship_by && $o->isOpen())<dt>{{ __('Ship by') }}</dt><dd>{{ bila($o->ship_by) }}</dd>@endif @if ($o->market_fee !== null && Gate::check('admin'))<dt>{{ __(':m fees', ['m' => $o->channelInfo()['name']]) }}</dt><dd>{{ rm($o->market_fee) }}</dd><dt>{{ __('You receive') }}</dt><dd>{{ rm($o->total - $o->returns->where('status', '!=', 'cancelled')->sum('refund') - $o->market_fee) }}</dd>@endif</dl>
        </section>
        @endif
        @if ($kd)
        <section class="kd"><h2>{{ $o->channelInfo()['name'] }}</h2>
            <div class="nk gd-o"><x-tanda :c="$o->channelInfo()" s="38" /><div><strong>{{ __('Order :n', ['n' => $kd->name]) }}</strong><span class="kelabu">{{ $kd->shop?->name }}</span></div></div>
            <p class="sf-s"><x-ico :n="! $kd->due_at && $kd->problem !== 'send' && ($kd->fulfilled_at || $kd->cancelled_at) ? 'ok' : 'jam'" s="18" /><span>{{ match (true) { $kd->problem === 'send' => __('Not updated yet'), $kd->due_at !== null => __('Waiting to be updated'), $kd->cancelled_at !== null => __('Cancelled there too'), $kd->fulfilled_at !== null => $kd->tracking ? __('Shipped, with tracking') : __('Shipped, no tracking'), default => __('Updated once the parcel leaves') } }}</span></p>
            <div class="tindak">@if ($kd->url())<a class="bt" href="{{ $kd->url() }}" target="_blank" rel="noopener"><x-ico n="mata" />{{ __('Open') }}</a>@endif<form method="post" action="{{ route('store.refresh', $o) }}">@csrf<button class="bt"><x-ico n="semula" />{{ __('Update') }}</button></form></div>
        </section>
        @endif
        <section class="kd"><h2>{{ __('Payment') }}</h2>
            @if ($o->atCounter())
            <div class="du"><span>{{ $o->payName() }}</span><span class="st b-ok">{{ __('Paid') }}</span></div>
            <dl class="butir jarak-a">@if ($o->rounding)<dt>{{ __('Rounding') }}</dt><dd>{{ rm($o->rounding) }}</dd>@endif @if ($o->tendered !== null)<dt>{{ __('Received') }}</dt><dd>{{ rm($o->tendered) }}</dd><dt>{{ __('Change given') }}</dt><dd>{{ rm($o->change()) }}</dd>@endif @if ($o->pay_ref)<dt>{{ __('Reference') }}</dt><dd>{{ $o->pay_ref }}</dd>@endif<dt>{{ __('Shift') }}</dt><dd>@can('sales')<a class="ln" href="{{ route('counter.shift', $o->till_shift_id) }}">{{ __('View shift') }}</a>@else-@endcan</dd></dl>
            @else
            <div class="du"><span>{{ $o->pay === 'paid' && $o->paid_at ? bila($o->paid_at) : Order::payNames()[$o->pay] }}</span><span class="st b-{{ $o->paid_at ? 'ok' : ($o->pay === 'cod' ? 'cod' : 'low') }}">{{ $o->paid_at ? __('Paid') : ($o->pay === 'cod' ? __('Collect :rm', ['rm' => rm($o->total)]) : __('Not paid')) }}</span></div>
            @if ($mp && $o->paid_at && $o->market_fee === null)<p class="kelabu">{{ __(':m keeps the money until the order is completed.', ['m' => $o->channelInfo()['name']]) }}</p>@endif
            @if ($o->proof)<a class="resit-p" href="{{ gambar($o->proof) }}" target="_blank"><img src="{{ gambar($o->proof) }}" alt="{{ __('Payment receipt') }}" loading="lazy"><span><strong>{{ __('Receipt from the buyer') }}</strong><small>{{ bila($o->proof_at) }}</small></span><x-ico n="mata" /></a>@endif
            @if ($o->paid_at)@if ($o->pay !== 'paid')<p class="kelabu">{{ bila($o->paid_at) }}</p>@endif @if ($o->payout && Gate::check('sales'))<a class="ln" href="{{ route('cod.show', $o->payout) }}">{{ __('View courier payment') }}</a>@endif @elseif ($o->pay === 'cod' && in_array($o->status, ['shipped', 'done']) && Gate::check('sales'))<form method="post" action="{{ route('orders.paid', $o) }}">@csrf<button class="bt"><x-ico n="duit" />{{ __('COD money received') }}</button></form>@endif
            <x-bayaran :o="$o" :l="$gerbang" />
            @endif
        </section>
        @if (Gate::check('sales') && ($o->seller || $sellers->isNotEmpty()))
        @php($nampak = Gate::check('admin') || ($o->seller?->user_id && $o->seller->user_id === auth()->id()))
        <section class="kd"><h2>{{ __('Seller') }}</h2>
            <div class="nk gd-o">@if ($o->seller)<x-muka :u="$o->seller->face()" s="38" />@else<i class="ikon-g"><x-ico n="orang" s="21" /></i>@endif<div><strong>{{ $o->seller?->name ?? __('No seller') }}</strong><span class="kelabu">{{ $o->seller?->kindName() ?? __('Nobody gets commission') }}</span></div>@if (Gate::check('admin') && ! $o->commission_paid && ! in_array($o->status, Order::VOID))<button type="button" class="bt" data-buka="p-penjual"><x-ico :n="$o->seller ? 'ubah' : 'tambah'" />{{ $o->seller ? __('Edit') : __('Choose') }}</button>@endif</div>
            @if ($o->seller && $nampak)@php([$ks, $kw] = \App\Support\Commission::state($o))<div class="du kom-o"><span class="st {{ $kw }}">{{ $ks }}</span><strong>{{ rm($o->commissionNow()) }}</strong></div>@endif
        </section>
        @endif
        @if ($gudang->isNotEmpty() && $o->isOpen())
        <section class="kd"><h2>{{ __('Warehouse') }}</h2>
            <div class="nk gd-o"><i class="ikon-g"><x-ico n="gudang" s="21" /></i><div><strong>{{ $o->warehouse?->name ?? __('Not chosen yet') }}</strong><span class="kelabu">{{ $o->warehouse ? ($o->stock_held ? $o->warehouse->place() : __('Waiting for stock here')) : __('Chosen once there is enough stock') }}</span></div>@if ($o->canRehome())<button type="button" class="bt" data-buka="p-gudang"><x-ico n="pindah" />{{ __('Switch') }}</button>@endif</div></section>
        @endif
    </div>
</div>
@if ($o->messages->contains(fn ($m) => $m->error))<x-sebab />@endif
@can('sales')@foreach ($o->payments->filter(fn ($p) => $p->status === 'paid' && $p->isStuck()) as $p)<x-bayaran-panel :p="$p->setRelation('order', $o)" />@endforeach @endcan
@if (Gate::check('admin') && $sellers->isNotEmpty() && ! $o->commission_paid)
<x-panel id="p-penjual" :title="__('Seller of this order')"><form method="post" action="{{ route('orders.seller', $o) }}">@csrf<x-penjual :all="$sellers" :now="$o->seller_id" /><p class="kelabu petua">{{ __('The commission is worked out again with today\'s rate.') }}</p>
    <div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="silang" />{{ __('Close') }}</button><button class="bt h"><x-ico n="ok" />{{ __('Save') }}</button></div></form></x-panel>
@endif
@if ($gudang->isNotEmpty() && $o->canRehome())
<x-panel id="p-gudang" :title="__('Send from')"><form method="post" action="{{ route('orders.warehouse', $o) }}">@csrf
    <div class="pilihan pil-g">@unless ($o->stock_held)<label><input type="radio" name="warehouse" value="" @checked(! $o->warehouse_id)><span><strong>{{ __('Choose for me') }}</strong><small>{{ __('The first warehouse with enough stock') }}</small></span></label>@endunless
        @foreach ($gudang as $w)@php($ini = $o->warehouse_id === $w->id)<label @class(['tak' => $o->stock_held && ! $ini && ! $cukup[$w->id]])><input type="radio" name="warehouse" value="{{ $w->id }}" @checked($ini) @disabled($o->stock_held && ! $ini && ! $cukup[$w->id])><span><strong>{{ $w->name }}</strong><small>{{ $w->place() }}</small></span>@if ($ini)<span class="st o-new">{{ __('Now') }}</span>@else<span class="st {{ $cukup[$w->id] ? 's-ok' : 's-out' }}">{{ $cukup[$w->id] ? __('Enough stock') : __('Not enough stock') }}</span>@endif</label>@endforeach</div>
    <div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="silang" />{{ __('Close') }}</button><button class="bt h"><x-ico n="ok" />{{ __('Save') }}</button></div></form></x-panel>
@endif
@can('sales')@if ($o->isOpen())
<x-panel id="p-ubah" :title="__('Edit order')" wide><form method="post" action="{{ route('orders.update', $o) }}">@csrf @method('put')
    @if ($s)<p class="nota-kos"><x-ico n="lori" s="18" /><span>{{ __('A courier is booked. Only the packer note can change unless you cancel the booking.') }}</span></p>@endif
    @if ($kd)<p class="kelabu">{{ __('Changes here stay in Orderia. :m keeps the address the buyer gave.', ['m' => $o->channelInfo()['name']]) }}</p>@endif
    @if ($mp)<p class="kelabu">{{ __('The address and courier come from :m.', ['m' => $o->channelInfo()['name']]) }}</p>@endif
    <div class="medan2">@unless ($mp)<x-alamat :c="$o" />
        <label class="md">{{ __('Courier') }}<select name="courier">@foreach ($couriers as $k => $x)<option value="{{ $k }}" @selected(old('courier', $o->courier) === $k)>{{ __($x['name']) }}</option>@endforeach</select></label>
        <label class="md">{{ __('Tracking number') }}<input name="tracking" maxlength="60" value="{{ old('tracking', $o->tracking) }}"></label>@endunless
        <label class="md pj">{{ __('Note for the packer') }}<textarea name="note" rows="2" maxlength="500">{{ old('note', $o->note) }}</textarea></label>@unless ($mp)<div class="pj"><x-beritahu :plan="$plan" :o="$o" /></div>@endunless</div>
    <div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="silang" />{{ __('Close') }}</button><button class="bt h"><x-ico n="ok" />{{ __('Save') }}</button></div></form></x-panel>
<x-panel id="p-batal" :title="__('Cancel order #:n?', ['n' => $o->number])"><form method="post" action="{{ route('orders.cancel', $o) }}">@csrf
    @if ($s)<p class="nota-kos"><x-ico n="lori" s="18" /><span>{{ __('Cancel the courier booking first, then try again.') }}</span></p>@endif
    <p>{{ __('The products go back to being available for other orders. This cannot be undone.') }}</p>
    @if ($kd && ! $kd->cancelled_at)<p class="nota-kos"><x-ico :n="$o->paid_at ? 'duit' : 'sambung'" s="18" /><span>{{ $o->paid_at ? __('It is cancelled in :m too, but the money is not sent back. Refund the buyer there.', ['m' => $o->channelInfo()['name']]) : __('It is cancelled in :m too.', ['m' => $o->channelInfo()['name']]) }}</span></p>@endif
    @if ($mp && $o->ext_status !== 'CANCELLED')<label class="md">{{ __('Reason sent to :m', ['m' => $o->channelInfo()['name']]) }}<select name="why">@foreach (\App\Support\MarketDesk::reasons($o) as $k => $n)<option value="{{ $k }}">{{ $n }}</option>@endforeach</select></label>@else
    <label class="md"><span>{{ __('Reason') }} <small>{{ __('(optional)') }}</small></span><input name="why" maxlength="300"></label>@endif
    <div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="kiri" />{{ __('Keep order') }}</button><button class="bt m"><x-ico n="silang" />{{ __('Cancel order') }}</button></div></form></x-panel>
@endif @endcan
@if ($s && $s->status === 'booked')@can('stock')
<x-panel id="p-nyah" :title="__('Cancel courier booking?')"><form method="post" action="{{ route('shipments.cancel', $s) }}">@csrf
    <p>{{ __('The courier will not collect this parcel, and its label can no longer be used. The order itself stays.') }}</p>
    <div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="kiri" />{{ __('Keep booking') }}</button><button class="bt m"><x-ico n="silang" />{{ __('Cancel booking') }}</button></div></form></x-panel>
@endcan @endif
</x-layout>
