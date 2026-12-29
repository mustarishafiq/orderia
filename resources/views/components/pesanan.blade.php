@props(['m', 'names', 'inside' => false])
@php
    [$t, $w] = $m->stage();
    $ch = $m::CHANNELS[$m->channel];
@endphp
<div @class(['psn', 'dalam' => $inside])>
    <i class="sl-{{ $m->channel }}"><x-ico :n="$ch['icon']" /><span class="sr">{{ $ch['name'] }}</span></i>
    <div>@if ($inside)<strong>{{ $names[$m->kind][0] }}</strong><span class="kelabu">{{ $m->address() }}</span>@else<strong class="nm">@if ($m->order){{ $m->order->name }} <a class="ln" href="{{ route('orders.show', $m->order_id) }}">#{{ $m->order->number }}</a>@else{{ __('Sample') }}@endif</strong><span class="kelabu">{{ $names[$m->kind][0] }}</span><span class="kelabu">{{ $m->address() }}</span>@endif</div>
    <div class="hujung"><span class="st {{ $w }}">{{ $t }}</span><small class="kelabu">{{ bila($m->created_at) }}</small></div>
    @if ($m->error)<p @class(['kelabu', 'turun' => $m->status === 'failed'])>{{ $m->error }}</p>@endif
    @if ($m->status === 'failed' && $m->order_id && Gate::check('sales'))<form method="post" action="{{ route('messages.again', $m) }}">@csrf<button class="bt"><x-ico n="semula" />{{ __('Send again') }}</button></form>@endif
</div>
