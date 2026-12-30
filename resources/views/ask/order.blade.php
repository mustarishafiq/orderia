@php
    $tunjuk = $s->form && ($s->kind !== 'wait' || $edit || $errors->any());
    $d = $s->doc;
    $jalan = $s->kind === 'doc' && in_array($d->status, ['waiting', 'sent'], true);
    // [ikon, warna, tajuk, ayat]
    $k = match ($s->kind) {
        'doc' => $jalan ? ['jam', 'kn', __('LHDN is checking your e-Invoice'), __('It usually takes a few minutes. This page updates by itself.')] : ['ok', 'hj', __('Your e-Invoice is ready'), $d->link() ? __('Open it at LHDN to see it or save a copy.') : __('LHDN accepted it.')],
        'late' => ['kalendar', 'kn', __('The time to ask has passed'), __('This sale is already in the shop\'s monthly e-Invoice to LHDN, so it can no longer have its own.')],
        'wait' => ['ok', 'hj', __('Request received'), ! $sold ? __('The shop sends it to LHDN once your payment is in.') : __('The shop will check it and send it to LHDN.')],
        default => ['silang', 'kn', __('No e-Invoice for this order'), __('The order was cancelled, returned or has nothing to pay. Contact the shop if this is wrong.')],
    };
    // Email tak diisi awal, sebab ia tiada pada label.
    $b = ['type' => 'person'] + ($o->phone ? [] : ['name' => '']) + $o->only(['name', 'address', 'postcode', 'city', 'state']);
@endphp
<x-awam :title="__('e-Invoice for #:n', ['n' => $o->number])" :t="$t" :sempit="! $tunjuk">
@if ($tunjuk)
<div class="aw-t"><h1>{{ __('e-Invoice for order #:n', ['n' => $o->number]) }}</h1><p class="kelabu">{{ __('Fill in the details as registered with LHDN.') }}</p></div>
@if ($s->kind === 'again')<p class="nota-kos"><x-ico n="amaran" s="18" /><span>{{ __('The last request did not go through: :why', ['why' => $s->say ?: __('Check the details and send again.')]) }}</span></p>
@elseif ($s->kind === 'wait')<p class="nota-kos"><x-ico n="amaran" s="18" /><span>{{ __('These details replace the ones you sent before.') }}</span></p>@endif
<form method="post" action="{{ route('ask.order', [$l->code, $o->number]) }}" class="gm ei-f">@csrf
<div class="gl">@include('einvoices.borang', ['awam' => true])</div>
<section class="kd ringkas"><h2>{{ __('Order #:n', ['n' => $o->number]) }}</h2>
    @include('ask.isi')
    <button class="bt h besar"><x-ico n="hantar" />{{ __('Send request') }}</button>
    <p class="kelabu">{{ __('Your details are used only for this e-Invoice and kept encrypted by the shop.') }}</p></section>
</form>
@else
<section class="kd aw-c" @if ($jalan) data-segar @endif>
    <i class="aw-i {{ $k[1] }}"><x-ico :n="$k[0]" s="28" /></i>
    <h1>{{ $k[2] }}</h1><p class="kelabu">{{ $k[3] }}</p>
    @if ($s->kind === 'doc')<dl class="butir"><dt>{{ __('e-Invoice') }}</dt><dd>{{ $d->number }}</dd><dt>{{ __('Order') }}</dt><dd>#{{ $o->number }}</dd><dt>{{ __('Total') }}</dt><dd>{{ rm($d->total) }}</dd>@if ($d->validated_at)<dt>{{ __('Accepted') }}</dt><dd>{{ bila($d->validated_at) }}</dd>@endif</dl>
        @if ($d->link())<a class="bt h besar" href="{{ $d->link() }}" target="_blank" rel="noopener"><x-ico n="mata" />{{ __('Open at LHDN') }}</a>@endif
    @else<div class="aw-o">@include('ask.isi')</div>@endif
    @if ($s->kind === 'wait')<a class="bt" href="{{ route('ask.order', [$l->code, $o->number, 'edit' => 1]) }}"><x-ico n="ubah" />{{ __('Change details') }}</a>
    @elseif (! $jalan && ! ($s->kind === 'doc' && $d->link()) && $t->phone)<a class="bt" href="https://wa.me/{{ $t->phone }}" target="_blank" rel="noopener"><x-ico n="wa" />{{ __('WhatsApp the shop') }}</a>@endif
</section>
@if ($s->kind === 'wait')<p class="kelabu aw-n">{{ $tell ? __('You get a message by :ch when your e-Invoice is ready.', ['ch' => implode(__(' and '), $tell)]) : __('Open this page again later to see the result.') }}</p>@endif
@endif
</x-awam>
