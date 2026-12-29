@if ($paginator->hasPages())
<nav class="halaman" aria-label="{{ __('Pages') }}">
    @if (method_exists($paginator, 'total'))<span>{{ __(':a to :b of :n', ['a' => number_format($paginator->firstItem()), 'b' => number_format($paginator->lastItem()), 'n' => number_format($paginator->total())]) }}</span>@else<span>{{ __('Page :n', ['n' => $paginator->currentPage()]) }}</span>@endif
    @if ($u = $paginator->previousPageUrl())<a class="bt" href="{{ $u }}" rel="prev"><x-ico n="kiri" /><span>{{ __('Previous') }}</span></a>@endif
    @if ($u = $paginator->nextPageUrl())<a class="bt" href="{{ $u }}" rel="next"><span>{{ __('Next') }}</span><x-ico n="kanan" /></a>@endif
</nav>
@endif
