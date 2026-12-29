@php($admin = Gate::check('admin'))
<x-layout :title="__('Commission payment')" at="commission" :back="$admin ? route('commission', ['tab' => 'payments']) : route('commission.show', $p->seller)">
<section class="kd profil">
    <x-muka :u="$p->seller->face()" s="52" /><div><h2>{{ $p->seller->name }}</h2><span class="kelabu">{{ $p->code() }}, {{ tarikh($p->paid_on) }}@if ($p->ref), {{ $p->ref }}@endif</span><span class="kelabu">{{ __('Recorded by :n', ['n' => $p->user?->name ?? '-']) }}</span></div>
    <dl class="tiga-n"><div><dt>{{ __('Commission') }}</dt><dd>{{ rm($p->amount) }}</dd></div>@if ($p->extra)<div><dt>{{ $p->extra > 0 ? __('Bonus') : __('Deduction') }}</dt><dd>{{ rm($p->extra) }}</dd></div>@endif<div class="ka"><dt>{{ __('Paid') }}</dt><dd>{{ rm($p->total()) }}</dd></div></dl>
    <div class="tindak"><a class="bt h" href="{{ route('commission.print', $p) }}" target="_blank"><x-ico n="cetak" />{{ __('Payment slip') }}</a>@if ($admin)<button type="button" class="bt x" data-buka="p-undur"><x-ico n="semula" />{{ __('Undo payment') }}</button>@endif</div>
</section>
@if ($p->extra_note)<p class="nota-kos"><x-ico n="nota" s="18" /><span>{{ $p->extra_note }}</span></p>@endif
<section class="kd jadual-kd"><div class="kh"><h2>{{ trans_choice(':n order in this payment|:n orders in this payment', $p->orders, ['n' => number_format($p->orders)]) }}</h2></div>
    @foreach ($orders as $o)<div class="tb tb-r"><span class="od2"><a class="ln" href="{{ route(Gate::check('agent') ? 'my.show' : 'orders.show', $o) }}">#{{ $o->number }}</a><span>{{ $o->name }}</span></span><span class="tk2 kelabu">{{ $o->pivot->amount < 0 ? __('Taken back after a return') : tarikh($o->created_at) }}</span><strong class="tr">{{ rm($o->pivot->amount) }}</strong></div>@endforeach
    {{ $orders->links('pager') }}
</section>
@if ($admin)<x-panel id="p-undur" :title="__('Undo this payment?')"><form method="post" action="{{ route('commission.undo', $p) }}">@csrf<p>{{ __('The commission for these orders will be ready to pay again. Use this only if the payment was recorded by mistake.') }}</p><div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="kiri" />{{ __('Keep payment') }}</button><button class="bt m"><x-ico n="semula" />{{ __('Undo payment') }}</button></div></form></x-panel>@endif
</x-layout>
