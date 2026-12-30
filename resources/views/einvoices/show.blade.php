@php
    $u = $i->cancelUntil();
    $sum = array_sum(array_column($i->data['lines'], 'sum'));
    $jalan = in_array($i->status, ['waiting', 'sent'], true);
    $lines = array_slice($i->data['lines'], 0, 60);
@endphp
<x-layout :title="$i->number" at="einvoices" :back="$i->kind === 'group' ? route('einvoices.month', $i->month->format('Y-m')) : route('einvoices')">
@if ($i->status === 'invalid')
<section class="kd perlu"><i><x-ico n="amaran" s="22" /></i><div><strong>{{ __('LHDN rejected this e-Invoice') }}</strong><p>{{ $i->why() ?: __('LHDN gave no reason.') }}</p></div>
    @if ($i->kind === 'invoice' && $i->order && ! in_array($i->order->status, \App\Models\Order::VOID))<a class="bt h" href="{{ route('einvoices.create', $i->order) }}"><x-ico n="ubah" />{{ __('Fix and make again') }}</a>@elseif ($i->kind === 'group')<a class="bt h" href="{{ route('einvoices.month', $i->month->format('Y-m')) }}"><x-ico n="kalendar" />{{ __('Open the month') }}</a>@endif</section>
@endif
<div class="g2" @if ($jalan) data-segar @endif>
<section class="kd ei-a">
    <div class="ei-p"><x-ei-ikon :k="$i->kind" /><div><h2>{{ $i->kindName() }}</h2><span class="kelabu">{{ $i->kind === 'group' ? $i->monthName().', '.trans_choice(':n order|:n orders', $i->orders, ['n' => number_format($i->orders)]) : __('Order #:n', ['n' => $i->order?->number]) }}</span></div><span class="st {{ $i->tone() }}">{{ $i->statusName() }}</span></div>
    @if ($jalan && $i->why())<p class="nota-kos"><x-ico n="jam" s="18" /><span>{{ $i->why() }}</span></p>@endif
    <div class="ei-l">@foreach ($lines as $x)<div class="du"><span>@if ($i->kind === 'invoice' && $x['qty'] > 1){{ $x['qty'] }} x @endif{{ $x['text'] }}</span><span>{{ rm($x['sum']) }}</span></div>@endforeach
        @if (count($i->data['lines']) > count($lines))<p class="kelabu">{{ __('And :n more lines in the printed copy.', ['n' => number_format(count($i->data['lines']) - count($lines))]) }}</p>@endif</div>
    <div class="jumlah">@if ($i->discount)<div class="du"><span>{{ __('Before discount') }}</span><span>{{ rm($sum) }}</span></div><div class="du"><span>{{ __('Discount') }}</span><span>{{ rm(-$i->discount) }}</span></div>@endif<div class="du"><span>{{ __('Tax') }}</span><span>{{ rm(0) }}</span></div><div class="du besar"><strong>{{ $i->isNote() ? __('Returned to buyer') : __('Total') }}</strong><strong>{{ rm($i->total) }}</strong></div></div>
    <div class="tindak">
        @if ($i->link())<a class="bt h" href="{{ $i->link() }}" target="_blank" rel="noopener"><x-ico n="mata" />{{ __('Open at LHDN') }}</a>@endif
        @if ($text !== '' && $i->kind === 'invoice' && $i->buyer('phone'))<a class="bt" href="https://wa.me/{{ $i->buyer('phone') }}?text={{ rawurlencode($text) }}" target="_blank" rel="noopener"><x-ico n="wa" />{{ __('Send to buyer') }}</a>@endif
        <a class="bt" href="{{ route('einvoices.print', $i) }}" target="_blank"><x-ico n="cetak" />{{ __('Print') }}</a>
        @if ($i->canCancel())<button type="button" class="bt x" data-buka="p-batal"><x-ico n="silang" />{{ __('Cancel e-Invoice') }}</button>@endif
    </div>
</section>
<div class="gl">
    @if ($qr)<section class="kd ei-q"><div>{!! $qr !!}</div><div><h2>{{ __('Checked by LHDN') }}</h2><p class="kelabu">{{ __('Anyone can scan this to see the e-Invoice at LHDN.') }}</p></div></section>@endif
    <section class="kd"><h2>{{ __('Buyer') }}</h2>
        @if ($i->buyer('type') === 'public')<p class="kelabu">{{ __('General public. LHDN wants this name when buyers are not listed.') }}</p>
        @else<dl class="butir"><dt>{{ __('Name') }}</dt><dd>{{ $i->buyer('name') }}</dd><dt>TIN</dt><dd>{{ $i->buyer('tin') }}</dd>@if ($i->buyer('id_no') !== str_repeat('0', 12))<dt>{{ ['NRIC' => 'MyKad', 'BRN' => __('Reg. no.'), 'PASSPORT' => __('Passport')][$i->buyer('id_type')] ?? '' }}</dt><dd>{{ $i->buyer('id_no') }}</dd>@endif<dt>{{ __('Phone') }}</dt><dd>{{ nomborTelefon($i->buyer('phone')) }}</dd><dt>{{ __('Address') }}</dt><dd>{{ implode(', ', array_filter([$i->buyer('address'), trim($i->buyer('postcode').' '.$i->buyer('city')), $i->buyer('state')])) }}</dd></dl>@endif</section>
    <section class="kd"><h2>{{ __('Record') }}</h2><dl class="butir ei-d2">
        @if ($i->order)<dt>{{ __('Order') }}</dt><dd><a class="ln" href="{{ route('orders.show', $i->order) }}">#{{ $i->order->number }}</a></dd>@endif
        @if ($i->parent)<dt>{{ __('For') }}</dt><dd><a class="ln" href="{{ route('einvoices.show', $i->parent) }}">{{ $i->parent->number }}</a></dd>@endif
        <dt>{{ __('Created') }}</dt><dd>{{ bila($i->created_at) }}, {{ $i->user?->name ?? __('Orderia') }}</dd>
        @if ($i->validated_at)<dt>{{ __('Accepted') }}</dt><dd>{{ bila($i->validated_at) }}</dd>@endif
        @if ($i->cancelled_at)<dt>{{ __('Cancelled') }}</dt><dd>{{ bila($i->cancelled_at) }}@if ($i->reason), {{ $i->reason }}@endif</dd>@endif
        @if ($u?->isFuture())<dt>{{ __('Can cancel') }}</dt><dd>{{ __('until :d', ['d' => bila($u)]) }}</dd>@endif
        @if ($i->uuid)<dt>{{ __('LHDN no.') }}</dt><dd class="ei-u">{{ $i->uuid }}</dd>@endif</dl></section>
    @if ($notes->isNotEmpty())<section class="kd"><h2>{{ __('Notes for this e-Invoice') }}</h2><div class="ei-b">@foreach ($notes as $n)<a href="{{ route('einvoices.show', $n) }}"><span><strong>{{ $n->number }}</strong><small>{{ rm(-$n->total) }}</small></span><span class="st {{ $n->tone() }}">{{ $n->statusName() }}</span><x-ico n="kanan" s="16" /></a>@endforeach</div></section>@endif
</div>
</div>
@if ($i->canCancel())<x-panel id="p-batal" :title="__('Cancel this e-Invoice?')"><form method="post" action="{{ route('einvoices.cancel', $i) }}">@csrf
    <p>{{ $i->kind === 'group' ? __('Its orders go back to waiting, and you can send the month again.') : __('The order itself stays as it is, and you can make a new e-Invoice for it.') }}</p>
    <label class="md">{{ __('Reason for LHDN') }}<input name="reason" required maxlength="300" value="{{ old('reason') }}" placeholder="{{ __('Example: wrong buyer details') }}"></label>
    <div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="kiri" />{{ __('Keep it') }}</button><button class="bt m"><x-ico n="silang" />{{ __('Cancel e-Invoice') }}</button></div></form></x-panel>@endif
</x-layout>
