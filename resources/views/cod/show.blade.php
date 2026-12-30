<x-layout :title="__('COD payment')" at="cod" :back="route('cod', ['tab' => 'paid'])">
<section class="kd profil">
    <x-tanda :c="$p->courierInfo()" s="52" /><div><h2>{{ __($p->courierInfo()['name']) }}</h2><span class="kelabu">{{ tarikh($p->received_on) }}@if ($p->ref), {{ $p->ref }}@endif</span><span class="kelabu">{{ __('Recorded by :n', ['n' => $p->user?->name ?? '-']) }}</span></div>
    <dl class="tiga-n"><div><dt>{{ __('COD total') }}</dt><dd>{{ rm($p->expected) }}</dd></div><div><dt>{{ __('Courier fee') }}</dt><dd>{{ rm($p->fee()) }}</dd></div><div class="ka"><dt>{{ __('Received') }}</dt><dd>{{ rm($p->received) }}</dd></div></dl>
    <div class="tindak"><button type="button" class="bt x" data-buka="p-undur"><x-ico n="semula" />{{ __('Undo payment') }}</button></div>
</section>
<section class="kd jadual-kd"><div class="kh"><h2>{{ trans_choice(':n order in this payment|:n orders in this payment', (int) $p->orders, ['n' => number_format($p->orders)]) }}</h2></div>
    @foreach ($orders as $o)<div class="tb tb-r"><span class="od2"><a class="ln" href="{{ route('orders.show', $o) }}">#{{ $o->number }}</a><span>{{ $o->name }}</span></span><span class="tk2 kelabu">{{ $o->tracking ?: __('No tracking yet') }}</span><strong class="tr">{{ rm($o->total) }}</strong></div>@endforeach
    {{ $orders->links('pager') }}
</section>
<x-panel id="p-undur" :title="__('Undo this payment?')"><form method="post" action="{{ route('cod.undo', $p) }}">@csrf<p>{{ __('All :n orders will be waiting for COD money again. Use this only if the payment was recorded by mistake.', ['n' => number_format($p->orders)]) }}</p><div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="kiri" />{{ __('Keep payment') }}</button><button class="bt m"><x-ico n="semula" />{{ __('Undo payment') }}</button></div></form></x-panel>
</x-layout>
