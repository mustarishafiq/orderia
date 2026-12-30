@php($s = $i->data['seller'])
@php($b = $i->data['buyer'])
@php($alamat = fn ($p) => implode(', ', array_filter([$p['address'], trim($p['postcode'].' '.$p['city']), $p['state']])))
<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>{{ $i->number }} | {{ $s['name'] }}</title>
<link rel="icon" href="{{ asset('img/ikon.svg') }}" type="image/svg+xml">
<link rel="stylesheet" href="{{ asset('css/po.css') }}?v={{ filemtime(public_path('css/po.css')) }}"><script src="{{ asset('js/app.js') }}?v={{ filemtime(public_path('js/app.js')) }}" defer></script></head>
<body class="slip-k">
<div class="bar"><strong>{{ $i->number }}</strong><button type="button" data-cetak><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" aria-hidden="true"><path d="M7 9V4h10v5M7 17H4V9h16v8h-3M7 14h10v6H7z"/></svg>{{ __('Print or save as PDF') }}</button></div>
<main>
    <header><div><h2>{{ $s['name'] }}</h2><p>{{ $alamat($s) }}</p><p>{{ nomborTelefon($s['phone']) }}@if ($s['email'] ?? ''), {{ $s['email'] }}@endif</p><p>TIN {{ $s['tin'] }}, {{ $s['id_type'] === 'BRN' ? __('Reg. no.') : 'MyKad' }} {{ $s['id_no'] }}</p><p>SST {{ $s['sst'] }}, MSIC {{ $s['msic'] }}</p></div>
        <div><h1>{{ $i->isNote() ? $i->kindName() : __('e-Invoice') }}</h1><p><b>{{ $i->number }}</b></p><p>{{ ($i->issued_at ?? $i->created_at)->format('d/m/Y H:i') }}</p>@if ($i->status !== 'valid')<p class="cop">{{ $i->statusName() }}</p>@endif @if ($i->mode !== 'production')<p class="cop">{{ $i->mode === 'demo' ? __('Sample, not sent to LHDN') : __('LHDN test system') }}</p>@endif</div></header>
    <section class="dua"><div><small>{{ __('Buyer') }}</small><b>{{ $b['name'] }}</b>@if (($b['type'] ?? '') !== 'public')<p>{{ $alamat($b) }}</p><p>{{ nomborTelefon($b['phone']) }}@if ($b['email']), {{ $b['email'] }}@endif</p>@endif<p>TIN {{ $b['tin'] }}@if (! in_array($b['id_no'], ['NA', str_repeat('0', 12)], true)), {{ ['NRIC' => 'MyKad', 'BRN' => __('Reg. no.'), 'PASSPORT' => __('Passport')][$b['id_type']] }} {{ $b['id_no'] }}@endif</p></div>
        <div>@if ($i->kind === 'group')<small>{{ __('Month') }}</small><b>{{ $i->monthName() }}</b>@else<small>{{ __('Order') }}</small><b>#{{ $i->order?->number }}</b>@endif @if ($i->parent)<small class="hantar-ke">{{ __('For e-Invoice') }}</small><b>{{ $i->parent->number }}</b><p>{{ $i->parent->uuid }}</p>@endif</div></section>
    <table><thead><tr><th>{{ __('Details') }}</th><th>{{ __('Quantity') }}</th><th>{{ __('Price per unit') }}</th><th>{{ __('Total') }}</th></tr></thead>
        <tbody>@foreach ($i->data['lines'] as $x)<tr><td><b>{{ $x['text'] }}</b><small>{{ __('Class :c', ['c' => $x['code']]) }}</small></td><td>{{ number_format($x['qty']) }}</td><td>{{ rm($x['price']) }}</td><td>{{ rm($x['sum']) }}</td></tr>@endforeach</tbody>
        <tfoot>@if ($i->discount)<tr><td colspan="3">{{ __('Discount') }}</td><td>{{ rm(-$i->discount) }}</td></tr>@endif<tr><td colspan="3">{{ __('Tax') }}</td><td>{{ rm(0) }}</td></tr><tr class="jum"><td colspan="3">{{ __('Total') }}</td><td>{{ rm($i->total) }}</td></tr></tfoot></table>
    @if ($i->uuid)<section class="sah">@if ($qr)<div>{!! $qr !!}</div>@endif<div><small>{{ __('LHDN number') }}</small><b>{{ $i->uuid }}</b>@if ($i->validated_at)<small>{{ __('Accepted') }}</small><b>{{ $i->validated_at->format('d/m/Y H:i') }}</b>@endif @if ($qr)<p>{{ __('Scan to check this e-Invoice at LHDN.') }}</p>@endif</div></section>@endif
</main>
</body>
</html>
