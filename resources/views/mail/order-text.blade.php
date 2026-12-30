{!! $text !!}
@if ($go && ! str_contains($text, $go[1]))

{!! $go[0] !!}: {!! $go[1] !!}
@endif


{!! $team->name !!}@if ($team->phone), {{ nomborTelefon($team->phone) }}@endif

