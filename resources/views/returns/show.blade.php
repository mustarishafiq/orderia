@php
    $o = $r->order;
    $langkah = [['pulang', __('Return started'), $r->created_at]];
    $r->parcel && $langkah[] = ['kotak', __('Parcel checked'), $r->received_at];
    ($r->refund || $r->status !== 'done') && ($r->refund || ! $r->parcel) && $langkah[] = ['duit', __('Money refunded'), $r->refunded_at];
    $semak = $r->status === 'waiting' && Gate::check('stock');
@endphp
<x-layout :title="__('Return for #:n', ['n' => $o->number])" at="returns" :back="route('returns', ['tab' => $r->status])">
<section class="kd">
    @if ($r->status === 'cancelled')<div class="batal"><x-ico n="silang" /><strong>{{ __('Return cancelled') }}</strong></div>
    @else<ol class="langkah n{{ count($langkah) }}">@foreach ($langkah as [$i, $n, $t])<li @class(['dah' => $t, 'kini' => $t && ($loop->last || ! $langkah[$loop->index + 1][2])])><i><x-ico :n="$i" /></i><strong>{{ $n }}</strong><small>{{ $t ? bila($t) : '' }}</small></li>@endforeach</ol>@endif
    <div class="tindak"><a class="bt" href="{{ route('orders.show', $o) }}"><x-ico n="order" />{{ __('View order') }}</a><a class="bt" href="https://wa.me/{{ $o->phone }}" target="_blank" rel="noopener"><x-ico n="wa" />WhatsApp</a>@if ($r->canCancel())<button class="bt x" data-buka="p-batal"><x-ico n="silang" />{{ __('Cancel return') }}</button>@endif</div>
</section>
<div class="g2">
    <div class="gl">
        @if ($semak)
        <form class="kd" method="post" action="{{ route('returns.receive', $r) }}" data-semak>@csrf
            <h2>{{ __('Check the parcel') }}</h2><p class="kelabu">{{ __('Good units go back to the shelf. Damaged units do not.') }}</p>
            <div class="baris">@foreach ($r->items as $i)
                <div class="semak" data-jangka="{{ $i->qty }}"><div class="nm"><x-pic :p="$i->item->product" :name="$i->item->name" /><div><strong>{{ $i->item->name }}</strong><span class="kelabu">{{ $i->item->variant ? $i->item->variant.', ' : '' }}{{ trans_choice(':n unit expected|:n units expected', $i->qty, ['n' => $i->qty]) }}</span><span class="st s-low" data-kurang-n="{{ __(':n not in the parcel', ['n' => ':n']) }}" hidden></span></div></div>
                @foreach (['good' => [__('Good'), $i->qty], 'damaged' => [__('Damaged'), 0]] as $k => [$n, $v])
                <div class="kira k-{{ $k }}"><span>{{ $n }}</span><div class="bil"><button type="button" class="bt" data-langkah="-1" aria-label="{{ __('Less :p', ['p' => $n]) }}"><x-ico n="tolak" /></button><input type="number" name="{{ $k }}[{{ $i->id }}]" min="0" max="{{ $i->qty }}" inputmode="numeric" value="{{ old($k)[$i->id] ?? $v }}" aria-label="{{ $n }}, {{ $i->item->name }}"><button type="button" class="bt" data-langkah="1" aria-label="{{ __('More :p', ['p' => $n]) }}"><x-ico n="tambah" /></button></div></div>
                @endforeach</div>
            @endforeach</div>
            <x-gudang class="jarak-a" :all="$gudang" :now="$o->warehouse_id" :label="__('Put the goods in')" />
            <button class="bt h besar"><x-ico n="ok" />{{ __('Check in parcel') }}</button>
        </form>
        @else
        <section class="kd"><h2>{{ __('Products') }}</h2><div class="baris">@foreach ($r->items as $i)
            <div class="pr"><x-pic :p="$i->item->product" :name="$i->item->name" s="52" /><div><strong>{{ $i->item->name }}</strong><span class="kelabu">{{ $i->item->variant ? $i->item->variant.', ' : '' }}{{ __(':n units', ['n' => $i->qty]) }}</span>
            @if ($r->received_at)<div class="cip-st">@if ($i->good)<span class="st b-ok">{{ __('Good') }} {{ $i->good }}</span>@endif @if ($i->damaged)<span class="st s-out">{{ __('Damaged') }} {{ $i->damaged }}</span>@endif @if ($i->missing())<span class="st b-low">{{ __(':n not in the parcel', ['n' => $i->missing()]) }}</span>@endif</div>@endif</div><strong>{{ rm($i->qty * $i->item->price) }}</strong></div>
        @endforeach</div>
        @if ($r->status === 'waiting')<p class="catat">{{ __('The store checks the parcel in when it arrives.') }}</p>@endif</section>
        @endif
    </div>
    <div class="gl">
        <section class="kd"><h2>{{ __('Refund') }}</h2>
            @if ($r->status === 'refund' && Gate::check('sales'))
            <form method="post" action="{{ route('returns.refund', $r) }}" class="borang">@csrf
                <p>{{ __('Send the money to the customer yourself, then record it here.') }}</p>
                <label class="md">{{ __('Amount (RM)') }}<input name="refund" required inputmode="decimal" pattern="[0-9]+(\.[0-9]{1,2})?" value="{{ old('refund', number_format($r->refund / 100, 2, '.', '')) }}"></label>
                <label class="md"><span>{{ __('Reference') }} <small>{{ __('(optional)') }}</small></span><input name="ref" maxlength="100" placeholder="{{ __('Example: transfer reference') }}" value="{{ old('ref') }}"></label>
                <button class="bt h besar"><x-ico n="duit" />{{ __('Money sent') }}</button>
                <p class="kelabu">{{ __('Up to :rm. Enter 0 to close without a refund.', ['rm' => rm($max)]) }}</p></form>
            @else
            <div class="du besar-rm"><strong>{{ $r->refund ? rm($r->refund) : __('No refund') }}</strong>@if ($r->refund && $r->status !== 'cancelled')<span class="st b-{{ $r->refunded_at ? 'ok' : 'low' }}">{{ $r->refunded_at ? __('Refunded') : __('Not refunded yet') }}</span>@endif</div>
            @if ($r->refund_ref)<p class="kelabu">{{ $r->refund_ref }}</p>@endif
            @if ($r->status === 'waiting' && $r->refund)<p class="kelabu">{{ __('Refund after the parcel is checked in.') }}</p>@endif
            @endif
        </section>
        <section class="kd"><h2>{{ __('Details') }}</h2><dl class="butir"><dt>{{ __('Reason') }}</dt><dd class="nk"><i class="ikon-r r-{{ $r->reason }}"><x-ico :n="$r::REASONS[$r->reason]" s="17" /></i>{{ $r->reasonName() }}</dd><dt>{{ __('Customer') }}</dt><dd>{{ $o->name }}<br><a class="ln" href="tel:+{{ $o->phone }}">{{ nomborTelefon($o->phone) }}</a></dd>@if ($r->tracking)<dt>{{ __('Tracking') }}</dt><dd>{{ $r->tracking }}</dd>@endif @if ($gudang->isNotEmpty() && $r->warehouse)<dt>{{ __('Warehouse') }}</dt><dd>{{ $r->warehouse->name }}</dd>@endif<dt>{{ __('Opened by') }}</dt><dd>{{ $r->user?->name ?? '-' }}</dd>@if ($r->note)<dt>{{ __('Note') }}</dt><dd class="catat">{{ $r->note }}</dd>@endif</dl></section>
    </div>
</div>
@if ($r->canCancel())<x-panel id="p-batal" :title="__('Cancel this return?')"><form method="post" action="{{ route('returns.cancel', $r) }}">@csrf<p>{{ __('Use this if the parcel is not coming back after all. The order stays as it was.') }}</p><div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="kiri" />{{ __('Keep return') }}</button><button class="bt m"><x-ico n="silang" />{{ __('Cancel return') }}</button></div></form></x-panel>@endif
</x-layout>
