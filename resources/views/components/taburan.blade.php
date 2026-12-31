{{-- Purata dan bilangan setiap bintang. --}}
@props(['s'])
<div class="ul-s"><div><b>{{ number_format($s['avg'], 1) }}</b><x-bintang :n="$s['avg']" s="20" /><small>{{ trans_choice('1 review|:n reviews', $s['n'], ['n' => number_format($s['n'])]) }}</small></div>
    <dl>@foreach ($s['bars'] as $k => $n)<div><dt><span aria-hidden="true">{{ $k }}</span><span class="sr">{{ __(':n out of 5 stars', ['n' => $k]) }}</span></dt><dd><i style="width: {{ $s['n'] ? round($n / $s['n'] * 100, 1) : 0 }}%"></i></dd><dd>{{ number_format($n) }}</dd></div>@endforeach</dl></div>
