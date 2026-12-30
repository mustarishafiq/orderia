@php
    use App\Support\PayDesk;
    $bayar = PayDesk::payable($o);
    $batal = in_array($o->status, \App\Models\Order::VOID, true);
    $k = match (true) {
        $o->paid_at !== null && ! $batal => ['ok', 'hj', __('Payment received'), __('Thank you. The shop is getting your order ready.')],
        $batal => ['silang', 'kn', __('This order was cancelled'), __('Contact the shop if you still want these items.')],
        default => ['amaran', 'kn', __('Nothing to pay here'), __('This order is not paid online. Contact the shop if this is wrong.')],
    };
    $wa = $t->phone ? "https://wa.me/$t->phone?text=".rawurlencode(__('Hi, I have a question about order #:n.', ['n' => $o->number])) : null;
@endphp
<x-awam :title="$bayar ? __('Pay for order #:n', ['n' => $o->number]) : $k[2]" :t="$t" sempit>
@if ($bayar)<x-bayar-kini :o="$o" utama />
@else
<section class="kd aw-c"><i class="aw-i {{ $k[1] }}"><x-ico :n="$k[0]" s="28" /></i><h1>{{ $k[2] }}</h1><p class="kelabu">{{ $k[3] }}</p></section>
@endif
<section class="kd ringkas by-r"><h2>{{ __('Order #:n', ['n' => $o->number]) }}</h2>
    <div class="ei-l">@foreach ($o->items as $x)<div class="du"><span>{{ $x->qty }} x {{ trim("$x->name $x->variant") }}</span><span>{{ rm($x->qty * $x->price) }}</span></div>@endforeach</div>
    <div class="jumlah"><div class="du"><span>{{ __('Shipping') }}</span><span>{{ $o->courier === 'self' ? __('Self pickup') : rm($o->shipping) }}</span></div><x-potong :o="$o" /><div class="du besar"><strong>{{ __('Total') }}</strong><strong>{{ rm($o->total) }}</strong></div></div>
    @if ($wa)<a class="bt" href="{{ $wa }}" target="_blank" rel="noopener"><x-ico n="wa" />{{ __('WhatsApp the shop') }}</a>@endif
</section>
</x-awam>
