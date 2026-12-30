{{-- Bila satu langkah panduan baru siap, tunjuk langkah seterusnya di halaman tempat admin berada. --}}
@props(['at' => null])
@php
    use App\Support\Guide;
    $kini = null;
    if (Gate::check('admin') && (auth()->user()->team->settings['guide']['on'] ?? false)) {
        $g = Guide::of(auth()->user()->team);
        $ada = array_keys(array_filter($g->done));
        $baru = array_diff($ada, session('panduan', $ada));
        session(['panduan' => $ada]);
        $kini = $baru && $at !== 'home' ? ($g->next() ?? 'tamat') : null;
    }
@endphp
@if ($kini)<section class="mu-s" role="status"><i class="mu-i"><x-ico n="ok" s="22" w="2.6" /></i><div><strong>{{ __(':a of :b steps done', ['a' => $g->count(), 'b' => count(Guide::STEPS)]) }}</strong><span>{{ $kini === 'tamat' ? __('Your shop is up and running.') : __('Next: :s', ['s' => Str::lcfirst(Guide::title($kini))]) }}</span></div>@unless ($kini === 'send' && $at === 'orders')<a class="bt h" href="{{ route('home', $kini === 'tamat' ? [] : ['guide' => 1]) }}"><x-ico n="kanan" />{{ $kini === 'tamat' ? __('Back to dashboard') : __('Next step') }}</a>@endunless</section>@endif
