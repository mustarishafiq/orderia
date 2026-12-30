@php
    $w = new \BaconQrCode\Writer(new \BaconQrCode\Renderer\ImageRenderer(new \BaconQrCode\Renderer\RendererStyle\RendererStyle(120, 0), new \BaconQrCode\Renderer\Image\SvgImageBackEnd));
    $qr = fn ($s) => substr($x = $w->writeString($s), strpos($x, '<svg'));
@endphp
<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>{{ __('Labels (:n)', ['n' => $orders->count()]) }} | {{ config('app.name') }}</title>
<link rel="icon" href="{{ asset('img/ikon.svg') }}" type="image/svg+xml">
<link rel="stylesheet" href="{{ asset('css/label.css') }}?v={{ filemtime(public_path('css/label.css')) }}"><script src="{{ asset('js/app.js') }}?v={{ filemtime(public_path('js/app.js')) }}" defer></script></head>
<body>
<div class="bar"><strong>{{ trans_choice(':n label|:n labels', $orders->count(), ['n' => $orders->count()]) }}</strong><span>{{ __('A6 paper, one order on each page.') }}</span><button type="button" data-cetak><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" aria-hidden="true"><path d="M7 9V4h10v5M7 17H4V9h16v8h-3M7 14h10v6H7z"/></svg>{{ __('Print') }}</button></div>
@if ($courier->isNotEmpty())<form class="bar kurier-l" method="post" action="{{ route('shipments.labels') }}">@csrf @foreach ($courier as $x)<input type="hidden" name="ids[]" value="{{ $x->id }}">@endforeach<span>{{ __(':n orders use the courier\'s own label and are not shown here.', ['n' => $courier->count()]) }}</span><button><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" aria-hidden="true"><path d="M3 6.500h11v10H3zM14 10h4l3 3v3.500h-7M7 19.500a2 2 0 1 0 0-4 2 2 0 0 0 0 4zM17 19.500a2 2 0 1 0 0-4 2 2 0 0 0 0 4z"/></svg>{{ __('Open courier labels') }}</button></form>@endif
@foreach ($orders as $o)
<section class="label">
    <header><div><strong>{{ __($o->courierInfo()['name']) }}</strong><span>{{ $o->tracking ?: __('No tracking yet') }}</span></div><em>{{ $o->courierInfo()['mark'] }}</em></header>
    @if ($o->pay === 'cod' && ! $o->paid_at)<div class="cod"><span>{{ __('Collect COD') }}</span><b>{{ rm($o->total) }}</b></div>@endif
    <div class="ke"><small>{{ __('To') }}</small><h1>{{ $o->name }}</h1><p>{{ nomborTelefon($o->phone) }}</p><p>{{ $o->address }}</p>@unless ($o->fromMarket() && $o->address)<p><b>{{ $o->postcode }}</b> {{ $o->city }}{{ $o->state && $o->city ? ', ' : '' }}{{ $o->state }}</p>@endunless</div>
    @php($minta = \App\Support\InvoiceAsk::url($ei, $o))
    <div class="isi"><div><ul>@foreach ($o->items->take(7) as $i)<li><b>{{ $i->qty }} x</b> {{ $i->name }} {{ $i->variant }}@if ($t = $i->contents()) <small>({{ $t }})</small>@endif</li>@endforeach @if ($o->items->count() > 7)<li>{{ __('and :n more products', ['n' => $o->items->count() - 7]) }}</li>@endif</ul>@if ($o->note)<p class="nota">{{ Str::limit($o->note, 160) }}</p>@endif</div>@if ($minta)<aside>{!! $qr($minta) !!}<span>{{ __('Need an e-Invoice? Scan this') }}</span></aside>@endif</div>
    <footer>{!! $qr((string) $o->number) !!}<div><b>#{{ $o->number }}</b><span>{{ tarikh($o->created_at) }}</span></div><div class="dari"><small>{{ __('From') }}</small><strong>{{ $team->name }}</strong><span>{{ $team->phone ? nomborTelefon($team->phone) : '' }}</span><span>{{ Str::limit($o->sender($team), 90) }}</span></div></footer>
</section>
@endforeach
</body>
</html>
