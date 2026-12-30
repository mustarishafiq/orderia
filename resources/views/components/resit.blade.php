@props(['title', 'team'])
{{-- Kertas resit 58 atau 80 mm. Lebarnya ikut kertas pencetak. --}}
<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>{{ $title }} | {{ $team->name }}</title>
<link rel="icon" href="{{ asset('img/ikon.svg') }}" type="image/svg+xml">
<link rel="stylesheet" href="{{ asset('css/resit.css') }}?v={{ filemtime(public_path('css/resit.css')) }}"><script src="{{ asset('js/app.js') }}?v={{ filemtime(public_path('js/app.js')) }}" defer></script></head>
<body data-resit-cetak>
<div class="bar"><strong>{{ $title }}</strong><button type="button" data-cetak><x-ico n="cetak" />{{ __('Print') }}</button></div>
<main><header><h1>{{ $team->name }}</h1>@if ($team->address)<p>{{ $team->address }}</p>@endif @if ($team->phone)<p>{{ nomborTelefon($team->phone) }}</p>@endif</header>{{ $slot }}</main>
</body>
</html>
