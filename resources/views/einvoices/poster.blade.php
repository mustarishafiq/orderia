@php($qr = preg_replace('/^<\?xml[^>]*>\s*/', '', (new \BaconQrCode\Writer(new \BaconQrCode\Renderer\ImageRenderer(new \BaconQrCode\Renderer\RendererStyle\RendererStyle(320, 0), new \BaconQrCode\Renderer\Image\SvgImageBackEnd)))->writeString($url)))
<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>{{ __('e-Invoice poster') }} | {{ $team->name }}</title>
<link rel="icon" href="{{ asset('img/ikon.svg') }}" type="image/svg+xml">
<link rel="stylesheet" href="{{ asset('css/po.css') }}?v={{ filemtime(public_path('css/po.css')) }}"><script src="{{ asset('js/app.js') }}?v={{ filemtime(public_path('js/app.js')) }}" defer></script></head>
<body class="poster">
<div class="bar"><strong>{{ __('e-Invoice poster') }}</strong><button type="button" data-cetak><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" aria-hidden="true"><path d="M7 9V4h10v5M7 17H4V9h16v8h-3M7 14h10v6H7z"/></svg>{{ __('Print') }}</button></div>
<main>
    <p class="ps-k">{{ $team->name }}</p>
    <h1>{{ __('Need an e-Invoice?') }}</h1>
    <div class="ps-q">{!! $qr !!}</div>
    <ol><li><b>1</b><span>{{ __('Scan this code with your phone') }}</span></li><li><b>2</b><span>{{ __('Enter your order number and phone number') }}</span></li><li><b>3</b><span>{{ __('Fill in your details and send') }}</span></li></ol>
    <p class="ps-u">{{ preg_replace('~^https?://~', '', $url) }}</p>
</main>
</body>
</html>
