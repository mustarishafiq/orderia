<x-resit :title="__('Shift report')" :team="$team">
<h2>{{ __('Shift report') }}</h2>
<dl><dt>{{ __('Counter') }}</dt><dd>{{ $s->warehouse->name }}</dd><dt>{{ __('Opened') }}</dt><dd>{{ $s->created_at->format('d/m/Y H:i') }}<br>{{ $s->user?->name }}</dd>@if ($s->closed_at)<dt>{{ __('Closed') }}</dt><dd>{{ $s->closed_at->format('d/m/Y H:i') }}<br>{{ $s->closer?->name }}</dd>@endif</dl>
<dl>@foreach ($sum->pay as $x)<dt>{{ $x->name }} ({{ number_format($x->n) }})</dt><dd>{{ rm($x->rm) }}</dd>@endforeach<dt class="b">{{ __('Total sales') }}</dt><dd class="b">{{ rm($sum->rm) }}</dd></dl>
<dl><dt>{{ __('Starting cash') }}</dt><dd>{{ rm($s->opening) }}</dd><dt>{{ __('Cash sales') }}</dt><dd>{{ rm($sum->cash) }}</dd><dt>{{ __('Cash put in') }}</dt><dd>{{ rm($sum->in) }}</dd><dt>{{ __('Cash taken out') }}</dt><dd>{{ rm(-$sum->out) }}</dd><dt>{{ __('Refunds') }}</dt><dd>{{ rm(-$sum->refund) }}</dd><dt class="b">{{ __('Should be') }}</dt><dd class="b">{{ rm($s->live ? $sum->expected : $s->expected) }}</dd>@unless ($s->live)<dt>{{ __('Counted') }}</dt><dd>{{ rm($s->counted) }}</dd><dt>{{ __('Difference') }}</dt><dd>{{ $s->result()[0] }}</dd>@endunless</dl>
@if ($s->note)<p>{{ $s->note }}</p>@endif
<div class="ttd"><span>{{ __('Signature') }}</span></div>
<p class="c">{{ __('Printed :t', ['t' => now()->format('d/m/Y H:i')]) }}</p>
</x-resit>
