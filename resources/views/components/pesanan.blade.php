@props(['m', 'names', 'inside' => false, 'again' => false])
@php
    [$t, $w] = $m->stage();
    $ch = $m::CHANNELS[$m->channel];
    // Sebab gagal ambil tempat alamat, supaya tinggi baris sama dengan yang lain. Ayat penuh ada dalam panel.
    $siapa = $m->order ? $m->order->name.' #'.$m->order->number : __('Sample');
    $lagi = $m->status === 'failed' && $m->order_id && Gate::check('sales') ? route('messages.again', $m) : null;
@endphp
<div @class(['psn', 'dalam' => $inside, 'gagal' => $again])>
    <i class="sl-{{ $m->channel }}"><x-ico :n="$ch['icon']" /><span class="sr">{{ $ch['name'] }}</span></i>
    <div>@if ($inside)<strong>{{ $names[$m->kind][0] }}</strong>@else<strong class="sp">@if ($m->order)<span>{{ $m->order->name }}</span><a class="ln" href="{{ route('orders.show', $m->order_id) }}">#{{ $m->order->number }}</a>@else{{ __('Sample') }}@endif</strong><span class="kelabu">{{ $names[$m->kind][0] }}</span>@endif
        @if ($m->error)<button type="button" @class(['sbb', 'turun' => $m->status === 'failed']) data-sebab="{{ $m->error }}" data-siapa="{{ $siapa }}" data-apa="{{ $names[$m->kind][0] }}" data-alamat="{{ $m->address() }}" data-lagi="{{ $lagi }}" aria-haspopup="dialog"><x-ico n="amaran" s="16" /><span>{{ $m->error }}</span></button>@else<span class="kelabu">{{ $m->address() }}</span>@endif</div>
    @if ($again)<div class="hujung">@if ($lagi)<form method="post" action="{{ $lagi }}">@csrf<button class="bt" aria-label="{{ __('Send again to :n', ['n' => $siapa]) }}"><x-ico n="hantar" />{{ __('Send again') }}</button></form>@endif<small class="kelabu">{{ bila($m->created_at) }}</small></div>
    @else<div class="hujung"><span class="st {{ $w }}">{{ $t }}</span><small class="kelabu">{{ bila($m->created_at) }}</small></div>@endif
</div>
