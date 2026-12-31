@php
    $w = new \BaconQrCode\Writer(new \BaconQrCode\Renderer\ImageRenderer(new \BaconQrCode\Renderer\RendererStyle\RendererStyle(120, 0), new \BaconQrCode\Renderer\Image\SvgImageBackEnd));
    $qr = $url ? substr($x = $w->writeString($url), strpos($x, '<svg')) : null;
    $kaki = $team->settings['receipt'] ?? null;
@endphp
<x-resit :title="__('Receipt #:n', ['n' => $o->number])" :team="$team">
<dl><dt>{{ __('Receipt') }}</dt><dd>#{{ $o->number }}</dd><dt>{{ __('Date') }}</dt><dd>{{ $o->created_at->format('d/m/Y H:i') }}</dd><dt>{{ __('Cashier') }}</dt><dd>{{ $o->user?->name ?? '-' }}</dd>@if ($o->phone)<dt>{{ __('Customer') }}</dt><dd>{{ $o->name }}</dd>@endif</dl>
<ul>@foreach ($o->items as $i)<li><b>{{ $i->name }} {{ $i->variant }}</b><span>{{ $i->qty }} x {{ rm($i->price) }}@if ($i->was) <s>{{ rm($i->was) }}</s>@endif</span><span>{{ rm($i->qty * $i->price) }}</span></li>@endforeach</ul>
<dl>@if ($o->discount || $o->rounding)<dt>{{ __('Products') }}</dt><dd>{{ rm($o->subtotal) }}</dd>@foreach ($o->cuts() as [$n, $x])<dt>{{ $n }}</dt><dd>{{ rm(-$x) }}</dd>@endforeach @endif @if ($o->rounding)<dt>{{ __('Rounding') }}</dt><dd>{{ rm($o->rounding) }}</dd>@endif <dt class="b">{{ __('Total') }}</dt><dd class="b">{{ rm($o->due()) }}</dd><dt>{{ $o->payName() }}</dt><dd>{{ rm($o->tendered ?? $o->due()) }}</dd>@if ($o->tendered !== null)<dt>{{ __('Change given') }}</dt><dd>{{ rm($o->change()) }}</dd>@endif @if ($o->pay_ref)<dt>{{ __('Reference') }}</dt><dd>{{ $o->pay_ref }}</dd>@endif</dl>
@if ($mata > 0 && $o->customer)<dl><dt>{{ __('Points from this sale') }}</dt><dd>{{ number_format($mata) }}</dd><dt>{{ __('Points balance') }}</dt><dd>{{ number_format($o->customer->points) }}</dd></dl>@endif
@if ($o->status === 'returned')<p class="c"><b>{{ __('Returned') }}</b></p>@endif
@if ($qr)<div class="qr">{!! $qr !!}<p>{{ __('Need an e-Invoice? Scan this') }}</p></div>@endif
<p class="c">{{ $kaki ?: __('Thank you for shopping with us!') }}</p>
</x-resit>
