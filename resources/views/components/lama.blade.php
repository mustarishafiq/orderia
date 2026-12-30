{{-- Satu order daripada sistem lama: baris senarai dan panel butirannya. --}}
@props(['o', 'who' => true])
@php
    [$t, $w] = $o->stage();
    $c = config("orderia.channels.$o->channel") ?? ['mark' => $o->channel ? mb_strtoupper(mb_substr($o->channel, 0, 1)) : '#', 'color' => '#5d7c79'];
    $tajuk = $o->ref ? '#'.ltrim($o->ref, '#') : __('Old order');
@endphp
<button type="button" class="ol-r" data-buka="p-lama{{ $o->id }}"><x-tanda :c="$c" s="38" /><span class="ol-n"><strong>{{ $tajuk }}</strong><small>{{ tarikh($o->placed_at) }}</small></span><span class="ol-b">{{ $o->what(2) ?: __('No products in the file') }}</span>@if ($who)<span class="ol-o"><span>{{ $o->name ?: '-' }}</span><small>{{ nomborTelefon($o->phone) }}</small></span>@endif<strong class="ol-j">{{ rm($o->total) }}</strong><span class="st {{ $w }}">{{ $t }}</span><x-ico n="kanan" s="16" /></button>
<x-panel :id="'p-lama'.$o->id" :title="$tajuk">
    <div class="ol-a"><div><b>{{ rm($o->total) }}</b><span>{{ implode(', ', array_filter([bila($o->placed_at), $o->channelName()])) }}</span></div><span class="st {{ $w }}">{{ $t }}</span></div>
    @if ($o->items)<ul class="ol-i">@foreach ($o->items as $i)<li><b>{{ $i['qty'] }} x</b><span>{{ $i['name'] }}</span>@if ($i['price'] !== null)<strong>{{ rm($i['price'] * $i['qty']) }}</strong>@endif</li>@endforeach</ul>@endif
    @if ($o->name || $o->address)<div class="ol-k"><i class="ikon-g"><x-ico n="pin" s="21" /></i><div>@if ($who && $o->customer_id)<a class="ln" href="{{ route('customers.show', $o->customer_id) }}">{{ $o->name ?: nomborTelefon($o->phone) }}</a>@else<strong>{{ $o->name }}</strong>@endif<span>{{ $o->address ?: nomborTelefon($o->phone) }}</span></div></div>@endif
    @if ($o->tracking)<div class="ol-k"><i class="ikon-g"><x-ico n="lori" s="21" /></i><div><strong>{{ $o->tracking }}</strong><span>{{ __('Tracking number') }}</span></div></div>@endif
    @if ($o->note)<p class="catat">{{ $o->note }}</p>@endif
    <div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="silang" />{{ __('Close') }}</button></div>
</x-panel>
