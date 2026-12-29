@php
    $w = new \BaconQrCode\Writer(new \BaconQrCode\Renderer\ImageRenderer(new \BaconQrCode\Renderer\RendererStyle\RendererStyle(76, 0), new \BaconQrCode\Renderer\Image\SvgImageBackEnd));
    $qr = substr($x = $w->writeString($l->code()), strpos($x, '<svg'));
@endphp
<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>{{ $l->code() }} | {{ $team->name }}</title>
<link rel="icon" href="{{ asset('img/ikon.svg') }}" type="image/svg+xml">
<link rel="stylesheet" href="{{ asset('css/po.css') }}?v={{ filemtime(public_path('css/po.css')) }}"><script src="{{ asset('js/app.js') }}?v={{ filemtime(public_path('js/app.js')) }}" defer></script></head>
<body>
<div class="bar"><strong>{{ $l->code() }}</strong><button type="button" data-cetak><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" aria-hidden="true"><path d="M7 9V4h10v5M7 17H4V9h16v8h-3M7 14h10v6H7z"/></svg>{{ __('Print or save as PDF') }}</button></div>
<main class="ambil">
    <header><div><h1>{{ __('Pick list :c', ['c' => $l->code()]) }}</h1><p>{{ $team->name }}, {{ $gudang && $l->warehouse ? $l->warehouse->name.', ' : '' }}{{ $l->created_at->format('d/m/Y H:i') }}, {{ $l->user?->name }}</p><p><b>{{ trans_choice(':n order|:n orders', $orders, ['n' => number_format($orders)]) }}, {{ trans_choice(':n unit|:n units', $lines->sum('need'), ['n' => number_format($lines->sum('need'))]) }}</b></p></div><div>{!! $qr !!}</div></header>
    <table><thead><tr><th>{{ __('Shelf') }}</th><th>{{ __('Product') }}</th><th>{{ __('Orders') }}</th><th>{{ __('Quantity') }}</th><th>{{ __('Picked') }}</th></tr></thead>
        <tbody>@foreach ($lines as $x)<tr><td><b>{{ $x->shelf ?? '-' }}</b></td><td><b>{{ $x->product->name }} {{ $x->product->variant }}</b><small>{{ $x->product->sku }}</small></td><td>@if ($x->orders <= 6){{ $by[$x->product->id]->map(fn ($o) => "#$o->number".($o->qty > 1 ? " x$o->qty" : ''))->implode(', ') }}@else{{ trans_choice(':n order|:n orders', $x->orders, ['n' => number_format($x->orders)]) }}@endif</td><td class="q">{{ number_format($x->need) }}</td><td><i></i></td></tr>@endforeach</tbody></table>
</main>
</body>
</html>
