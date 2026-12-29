@props(['c', 's' => 26])
<i {{ $attributes->class('tanda') }} aria-hidden="true" style="--c: {{ $c['color'] }}; --s: {{ $s }}px">{{ $c['mark'] }}</i>
