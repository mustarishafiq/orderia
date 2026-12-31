@php
    $self = $o->courier === 'self';
    $langkah = [['new', 'order', __('Received'), $o->created_at], ['processing', 'kotak', __('Being packed'), $o->processed_at], $self ? ['ready', 'kedai', __('Ready'), $o->packed_at] : ['shipped', 'lori', __('Shipped'), $o->shipped_at], ['done', 'ok', $self ? __('Collected') : __('Delivered'), $o->done_at]];
    $ke = ['new' => 0, 'processing' => 1, 'ready' => $self ? 2 : 1, 'shipped' => $self ? 3 : 2, 'done' => 3][$o->status] ?? null;
    $url = $o->shipment?->awb === $o->tracking && str_starts_with((string) $o->shipment?->track_url, 'https://') ? $o->shipment->track_url : null;
    $wa = $t->phone ? "https://wa.me/$t->phone?text=".rawurlencode(__('Hi, I have a question about order #:n.', ['n' => $o->number])) : null;
    $h = \App\Support\Hours::seen($t);
    $lewat = $h && ! $h->open() && in_array($o->status, ['new', 'processing', 'ready'], true) ? $h->next() : null;
    $online = \App\Support\PayDesk::payable($o) && ($o->pay === 'online' || ($f->online && \App\Support\PayDesk::offered()));
    $bayar = $o->wantsProof() && $f->bank_account;
@endphp
<x-awam :title="__('Order #:n', ['n' => $o->number])" :t="$t" :f="$f">
<div class="gm sf-o">
<div class="gl">
    <section class="kd aw-c">
        <i class="aw-i {{ $k[1] }}"><x-ico :n="$k[0]" s="28" /></i>
        <h1>{{ $k[2] }}</h1><p class="kelabu">{{ $k[3] }}</p>
        @if ($lewat)<p class="wb-o kecil"><x-ico n="bulan" s="18" /><span>{{ __('The shop is closed now and opens :t.', ['t' => \App\Support\Hours::when($lewat)]) }}</span></p>@endif
        @if ($ke !== null)<ol class="langkah l4">@foreach ($langkah as [$s, $i, $n, $w])<li @class(['dah' => $loop->index <= $ke, 'kini' => $loop->index === $ke]) @if ($loop->index === $ke) aria-current="step" @endif><i><x-ico :n="$i" /></i><strong>{{ $n }}</strong><small>{{ $loop->index <= $ke && $w ? tarikh($w) : '' }}</small></li>@endforeach</ol>@endif
        @if ($o->tracking && ! $self)<div class="sf-tr"><span><small>{{ __($o->courierInfo()['name']) }}</small><strong>{{ $o->tracking }}</strong></span>@if ($url)<a class="bt l" href="{{ $url }}" target="_blank" rel="noopener"><x-ico n="lori" />{{ __('Track') }}</a>@else<button type="button" class="bt l" data-salin="{{ $o->tracking }}"><x-ico n="salin" /><span>{{ __('Copy') }}</span></button>@endif</div>@endif
    </section>
    @if ($mata)@include('shop.mata')@endif
    @if ($ulas)@include('shop.ulas')@endif
    @if ($online)<x-bayar-kini :o="$o" />@endif
    @if ($bayar)
    <section class="kd sf-b"><h2>{{ $online ? __('Or pay by bank transfer') : __('Pay by bank transfer') }}</h2>
        <dl><div><dt>{{ __('Amount') }}</dt><dd class="besar">{{ rm($o->total) }}</dd><button type="button" class="bt" data-salin="{{ number_format($o->total / 100, 2, '.', '') }}"><x-ico n="salin" /><span>{{ __('Copy') }}</span></button></div>
            <div><dt>{{ $f->bank_name }}</dt><dd>{{ $f->bank_account }}</dd><button type="button" class="bt" data-salin="{{ $f->bank_account }}"><x-ico n="salin" /><span>{{ __('Copy') }}</span></button></div>
            <div><dt>{{ __('Account holder') }}</dt><dd>{{ $f->bank_holder }}</dd></div><div><dt>{{ __('Reference') }}</dt><dd>#{{ $o->number }}</dd></div></dl>
        @if ($sebelum)<p class="nota-kos"><x-ico n="jam" s="18" /><span>{{ __('Pay before :d, or the order is cancelled by itself.', ['d' => bila($sebelum)]) }}</span></p>@endif
        <form method="post" enctype="multipart/form-data" class="sf-up" id="receipt">@csrf
            <label class="foto"><span class="pic w0" style="--s: 72px" data-lihat aria-hidden="true"><x-ico :n="$o->proof ? 'ok' : 'foto'" s="26" /></span><span><strong>{{ $o->proof ? __('Receipt sent') : __('Choose the receipt') }}</strong><small>{{ $o->proof ? __('Sent :t. Choose another one to replace it.', ['t' => bila($o->proof_at)]) : __('A screenshot or photo, JPG or PNG') }}</small></span><input type="file" name="photo" accept="image/jpeg,image/png,image/webp" data-foto class="sr" required></label>
            <button @class(['bt', 'besar', 'h' => ! $o->proof])><x-ico n="hantar" />{{ $o->proof ? __('Send another receipt') : __('Send receipt') }}</button></form>
    </section>
    @endif
</div>
<section class="kd ringkas"><h2>{{ __('Order #:n', ['n' => $o->number]) }}</h2>
    <div class="sf-l kecil">@foreach ($o->items as $i)<div>@if ($i->product?->shop && $i->product->active && $f->open)<x-sfoto :f="$f" :p="$i->product" s="48" />@else<span class="pic w{{ $i->id % 5 }}" style="--s: 48px" aria-hidden="true">{{ inisial($i->name) }}</span>@endif<div><strong>{{ $i->name }}</strong><span class="kelabu">{{ $i->qty }} x {{ rm($i->price) }}{{ $i->variant ? ', '.$i->variant : '' }}</span></div><b>{{ rm($i->qty * $i->price) }}</b></div>@endforeach</div>
    <div class="jumlah"><div class="du"><span>{{ __('Shipping') }}</span><span>{{ $self ? __('Self pickup') : rm($o->shipping) }}</span></div><x-potong :o="$o" /><div class="du besar"><strong>{{ __('Total') }}</strong><strong>{{ rm($o->total) }}</strong></div></div>
    <dl class="butir"><dt>{{ __('Payment') }}</dt><dd>{{ $o->paid_at ? __('Paid') : ($o->pay === 'cod' ? ($self ? __('Pay when you collect') : __('Pay the courier')) : ($o->pay === 'online' ? __('Online payment') : __('Bank transfer'))) }}</dd>
        @if ($self)<dt>{{ __('Collect at') }}</dt><dd>{{ $o->sender($t) ?: __('Ask the shop') }}</dd>@if ($h)<dt>{{ __('Shop hours') }}</dt><dd>@foreach ($h->lines() as $x)<span>{{ $x }}</span>@endforeach @if ($h->closing())<button type="button" class="ln" data-buka="p-waktu">{{ __('See closed days') }}</button>@endif</dd>@endif @else<dt>{{ __('Send to') }}</dt><dd>{{ $o->name }}@if ($o->city), {{ $o->city }}, {{ $o->state }}@endif</dd>@endif</dl>
    <div class="sf-w">@if ($wa)<a class="bt" href="{{ $wa }}" target="_blank" rel="noopener"><x-ico n="wa" />{{ __('WhatsApp the shop') }}</a>@endif @if ($invois)<a class="bt" href="{{ $invois }}"><x-ico n="invois" />{{ __('Ask for an e-Invoice') }}</a>@endif</div>
</section>
</div>
<p class="kelabu aw-n">{{ __('Save this page to check your order again later.') }}</p>
</x-awam>
