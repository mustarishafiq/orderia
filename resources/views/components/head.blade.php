@props(['title', 'jenama' => null])
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#0a7d72">
<title>{{ $title === $jenama ? $title : $title.' | '.($jenama ?? config('app.name')) }}</title>
@unless ($jenama)<link rel="manifest" href="{{ asset('manifest.webmanifest') }}">@endunless

<link rel="icon" href="{{ asset('img/ikon.svg') }}" type="image/svg+xml">
<link rel="apple-touch-icon" href="{{ asset('img/ikon-192.png') }}">
<link rel="preload" href="{{ asset('font/figtree.woff2') }}" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ filemtime(public_path('css/app.css')) }}">
<script src="{{ asset('js/app.js') }}?v={{ filemtime(public_path('js/app.js')) }}" defer></script>
