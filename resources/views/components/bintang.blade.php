{{-- Rating sebagai lima bintang. Separuh bintang ditunjuk ikut nilainya. --}}
@props(['n', 's' => 18])
<span {{ $attributes->class('btg') }} role="img" aria-label="{{ __(':n out of 5 stars', ['n' => rtrim(rtrim(number_format($n, 1), '0'), '.')]) }}" style="--n: {{ round($n / 5 * 100, 1) }}%; --s: {{ $s }}px"></span>
