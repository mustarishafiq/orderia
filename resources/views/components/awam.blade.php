{{-- Halaman awam atas nama kedai, tanpa menu dan tanpa log masuk. Kedai online hantar $f untuk pautan, troli dan pratonton. --}}
@props(['title', 't', 'sempit' => false, 'f' => null, 'n' => null, 'jumlah' => 0, 'kongsi' => null])
@php($tutup = $f && ! $f->open)
<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>@if (! $kongsi || $tutup)<meta name="robots" content="noindex, nofollow">@endif <x-head :title="$title" :jenama="$kongsi ? $t->name : null" />
@if ($kongsi)<meta name="description" content="{{ $kongsi[1] }}"><meta property="og:type" content="website"><meta property="og:site_name" content="{{ $t->name }}"><meta property="og:title" content="{{ $kongsi[0] }}"><meta property="og:description" content="{{ $kongsi[1] }}"><meta property="og:url" content="{{ url()->current() }}">@if ($kongsi[2])<meta property="og:image" content="{{ $kongsi[2] }}">@endif @endif
</head>
<body @class(['awam', 'sf' => $f, 'sf-ada' => $n])>
<header>@if ($f)<a class="aw-r" href="{{ route('shop', $f->slug) }}"><span class="aw-m" aria-hidden="true">{{ inisial($t->name) }}</span><strong>{{ $t->name }}</strong></a>@else<span class="aw-m" aria-hidden="true">{{ inisial($t->name) }}</span><strong>{{ $t->name }}</strong>@endif <x-lang />@if ($n !== null)<a class="aw-b" href="{{ route('shop.checkout', $f->slug) }}" aria-label="{{ __('Cart') }}"><x-ico n="beg" s="23" /><em data-bil @if (! $n) hidden @endif>{{ $n }}</em></a>@endif</header>
@if ($tutup)<p class="sf-p"><x-ico n="mata" s="18" /><span>{{ __('The shop is closed. Only you and your staff can see this page.') }}</span></p>@endif
<main @class(['sempit' => $sempit])>
    <x-mesej />
    {{ $slot }}
</main>
<footer><span>{{ __('Powered by') }}</span><img src="{{ asset('img/logo.svg') }}" alt="{{ config('app.name') }}" height="22"></footer>
@if ($f && $h = \App\Support\Hours::seen($t))<x-waktu-panel :h="$h" />@endif
@if ($n !== null && $f)<a class="sf-bar" href="{{ route('shop.checkout', $f->slug) }}" data-bar @if (! $n) hidden @endif><x-ico n="beg" /><span data-bar-n>{{ trans_choice(':n item|:n items', $n, ['n' => $n]) }}</span><strong data-bar-rm>{{ rm($jumlah) }}</strong><x-ico n="kanan" s="18" /></a>@endif
</body>
</html>
