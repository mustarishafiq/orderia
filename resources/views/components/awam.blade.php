{{-- Halaman awam atas nama kedai, tanpa menu dan tanpa log masuk. --}}
@props(['title', 't', 'sempit' => false])
<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head><meta name="robots" content="noindex, nofollow"><x-head :title="$title" /></head>
<body class="awam">
<header><span class="aw-m" aria-hidden="true">{{ inisial($t->name) }}</span><strong>{{ $t->name }}</strong><x-lang /></header>
<main @class(['sempit' => $sempit])>
    <x-mesej />
    {{ $slot }}
</main>
<footer><span>{{ __('Powered by') }}</span><img src="{{ asset('img/logo.svg') }}" alt="{{ config('app.name') }}" height="22"></footer>
</body>
</html>
