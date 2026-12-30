<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>{{ $b->receipt() }} | {{ $o->title() }}</title>
<link rel="icon" href="{{ asset('img/ikon.svg') }}" type="image/svg+xml">
<link rel="stylesheet" href="{{ asset('css/po.css') }}?v={{ filemtime(public_path('css/po.css')) }}"><script src="{{ asset('js/app.js') }}?v={{ filemtime(public_path('js/app.js')) }}" defer></script></head>
<body>
<div class="bar"><strong>{{ $b->receipt() }}</strong><button type="button" data-cetak><x-ico n="cetak" />{{ __('Print or save as PDF') }}</button></div>
<main>
    <header><div><h2>{{ $o->title() }}</h2>@if ($o->reg_no)<p>{{ $o->reg_no }}</p>@endif<p>{{ $o->address }}</p><p>{{ implode(', ', array_filter([$o->phone ? nomborTelefon($o->phone) : null, $o->email])) }}</p></div><div><h1>{{ __('Receipt') }}</h1><p><b>{{ $b->receipt() }}</b></p><p>{{ $b->paid_at->format('d/m/Y') }}</p>@if ($b->test)<span class="cop">{{ __('Test, no money came in') }}</span>@endif</div></header>
    <section class="dua"><div><small>{{ __('Received from') }}</small><b>{{ $t->name }}</b><p>{{ $t->address }}</p><p>{{ $t->phone ? nomborTelefon($t->phone) : '' }}</p></div><div><small>{{ __('Paid with') }}</small><b>{{ $b->howName() }}</b>@if ($b->ref)<p>{{ $b->ref }}</p>@endif</div></section>
    <table class="dua-l"><thead><tr><th>{{ __('Item') }}</th><th>{{ __('Amount') }}</th></tr></thead>
        <tbody><tr><td><b>{{ config('app.name') }} {{ $b->plan_name }}, {{ $b->length() }}</b><small>{{ $b->from_at->format('d/m/Y') }} - {{ \App\Support\Sub::last($b->until_at)->format('d/m/Y') }}</small>@if ($b->extra_days)<small>{{ trans_choice('Includes :n day carried over|Includes :n days carried over', $b->extra_days, ['n' => $b->extra_days]) }}</small>@endif</td><td>{{ rm($b->amount) }}</td></tr></tbody>
        <tfoot><tr class="jum"><td>{{ __('Total paid') }}</td><td>{{ rm($b->amount) }}</td></tr></tfoot></table>
</main>
</body>
</html>
