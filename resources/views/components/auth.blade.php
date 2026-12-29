@props(['title', 'sub' => null])
<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head><x-head :title="$title" /></head>
<body class="masuk">
<main class="masuk-kiri">
    <a class="jenama" href="{{ route('login') }}"><img src="{{ asset('img/logo.svg') }}" alt="{{ config('app.name') }}" height="40"></a>
    <div class="masuk-borang">
        <h1>{{ $title }}</h1>
        @if ($sub)<p class="kelabu">{{ $sub }}</p>@endif
        <x-mesej />
        {{ $slot }}
    </div>
    <x-lang />
</main>
<aside class="masuk-kanan" aria-hidden="true">
    <img src="{{ asset('img/masuk.webp') }}" alt="">
    <div class="masuk-kad">
        <span class="ka"><x-ico n="order" /></span><strong>{{ __('New orders') }}</strong><em>42</em>
        <span class="kb"><x-ico n="kotak" /></span><strong>{{ __('Processing') }}</strong><em>18</em>
        <span class="kc"><x-ico n="lori" /></span><strong>{{ __('Waiting pickup') }}</strong><em>27</em>
    </div>
</aside>
</body>
</html>
