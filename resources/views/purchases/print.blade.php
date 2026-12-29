<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>{{ $p->code() }} | {{ $team->name }}</title>
<link rel="icon" href="{{ asset('img/ikon.svg') }}" type="image/svg+xml">
<link rel="stylesheet" href="{{ asset('css/po.css') }}?v={{ filemtime(public_path('css/po.css')) }}"><script src="{{ asset('js/app.js') }}?v={{ filemtime(public_path('js/app.js')) }}" defer></script></head>
<body>
<div class="bar"><strong>{{ $p->code() }}</strong><button type="button" data-cetak><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" aria-hidden="true"><path d="M7 9V4h10v5M7 17H4V9h16v8h-3M7 14h10v6H7z"/></svg>{{ __('Print or save as PDF') }}</button></div>
<main>
    <header><div><h2>{{ $team->name }}</h2><p>{{ $team->address }}</p><p>{{ $team->phone ? nomborTelefon($team->phone) : '' }}</p></div><div><h1>{{ __('Purchase order') }}</h1><p><b>{{ $p->code() }}</b></p><p>{{ ($p->ordered_at ?? $p->created_at)->format('d/m/Y') }}</p></div></header>
    <section class="dua"><div><small>{{ __('Supplier') }}</small><b>{{ $p->supplier?->name ?? '-' }}</b><p>{{ $p->supplier?->contact }}</p><p>{{ $p->supplier?->address }}</p><p>{{ $p->supplier?->phone ? nomborTelefon($p->supplier->phone) : '' }}</p></div><div><small>{{ __('Expected to arrive') }}</small><b>{{ $p->expect_on?->format('d/m/Y') ?? '-' }}</b>@if ($p->warehouse?->address)<small class="hantar-ke">{{ __('Deliver to') }}</small><b>{{ $p->warehouse->name }}</b><p>{{ $p->warehouse->fullAddress() }}</p><p>{{ nomborTelefon($p->warehouse->phone) }}</p>@endif</div></section>
    <table><thead><tr><th>{{ __('Product') }}</th><th>{{ __('Quantity') }}</th><th>{{ __('Price per unit') }}</th><th>{{ __('Total') }}</th></tr></thead>
        <tbody>@foreach ($p->items as $i)<tr><td><b>{{ $i->product->name }} {{ $i->product->variant }}</b><small>{{ $i->product->sku }}</small></td><td>{{ number_format($i->qty) }}</td><td>{{ rm($i->cost) }}</td><td>{{ rm($i->qty * $i->cost) }}</td></tr>@endforeach</tbody>
        <tfoot><tr><td colspan="3">{{ __('Shipping') }}</td><td>{{ rm($p->shipping) }}</td></tr><tr class="jum"><td colspan="3">{{ __('Total') }}</td><td>{{ rm($p->subtotal + $p->shipping) }}</td></tr></tfoot></table>
    @if ($p->note)<p class="nota">{{ $p->note }}</p>@endif
</main>
</body>
</html>
