<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>{{ $p->code() }} | {{ $team->name }}</title>
<link rel="icon" href="{{ asset('img/ikon.svg') }}" type="image/svg+xml">
<link rel="stylesheet" href="{{ asset('css/po.css') }}?v={{ filemtime(public_path('css/po.css')) }}"><script src="{{ asset('js/app.js') }}?v={{ filemtime(public_path('js/app.js')) }}" defer></script></head>
<body class="slip-k">
<div class="bar"><strong>{{ $p->code() }}</strong><button type="button" data-cetak><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" aria-hidden="true"><path d="M7 9V4h10v5M7 17H4V9h16v8h-3M7 14h10v6H7z"/></svg>{{ __('Print or save as PDF') }}</button></div>
<main>
    <header><div><h2>{{ $team->name }}</h2><p>{{ $team->address }}</p><p>{{ $team->phone ? nomborTelefon($team->phone) : '' }}</p></div><div><h1>{{ __('Commission slip') }}</h1><p><b>{{ $p->code() }}</b></p><p>{{ $p->paid_on->format('d/m/Y') }}</p></div></header>
    <section class="dua"><div><small>{{ __('Paid to') }}</small><b>{{ $s->name }}</b><p>{{ $s->phone ? nomborTelefon($s->phone) : '' }}</p><p>{{ trim($s->bank.' '.trim(chunk_split((string) $s->account, 4, ' '))) }}</p></div><div><small>{{ __('Reference') }}</small><b>{{ $p->ref ?: '-' }}</b></div></section>
    <table><thead><tr><th>{{ __('Order') }}</th><th>{{ __('Date') }}</th><th>{{ __('Products after discount') }}</th><th>{{ __('Commission') }}</th></tr></thead>
        <tbody>@foreach ($orders as $o)<tr><td><b>#{{ $o->number }}</b>@if ($o->pivot->amount < 0)<small>{{ __('Taken back after a return') }}</small>@endif</td><td>{{ $o->created_at->format('d/m/Y') }}</td><td>{{ rm($o->subtotal - $o->discount) }}</td><td>{{ rm($o->pivot->amount) }}</td></tr>@endforeach</tbody>
        <tfoot>@if ($p->extra)<tr><td colspan="3">{{ __('Commission') }}</td><td>{{ rm($p->amount) }}</td></tr><tr><td colspan="3">{{ $p->extra_note ?: ($p->extra > 0 ? __('Bonus') : __('Deduction')) }}</td><td>{{ rm($p->extra) }}</td></tr>@endif<tr class="jum"><td colspan="3">{{ __('Total') }}</td><td>{{ rm($p->total()) }}</td></tr></tfoot></table>
</main>
</body>
</html>
