@props(['o'])
@foreach ($o->cuts() as [$n, $x])<div class="du"><span>{{ $n }}</span><span>{{ rm(-$x) }}</span></div>@endforeach
