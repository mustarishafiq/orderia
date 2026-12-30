{!! $title !!}
@foreach ($facts['tiles'] ?? [] as [$k, $v])

{!! $k !!}: {!! $v !!}
@endforeach
@foreach ($rows as $x)

- {!! $x['title'] !!}@if ($x['text']) ({!! $x['text'] !!})@endif

  {!! $x['url'] !!}
@endforeach

{!! __('You asked for these emails about :shop.', ['shop' => $u->team->name]) !!}
{!! __('Change or stop them') !!}: {!! route('alerts.settings') !!}
