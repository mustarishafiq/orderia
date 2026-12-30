@props(['p'])
<x-panel id="p-selesai{{ $p->id }}" :title="__('Mark as settled?')"><form method="post" action="{{ route('payments.solve', $p) }}">@csrf
    <p>{{ __(':rm from order #:n. Refund the buyer in your :g account first. Orderia does not move the money.', ['rm' => rm($p->amount), 'n' => $p->order->number, 'g' => $p->link->name()]) }}</p>
    <div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="silang" />{{ __('Close') }}</button><button class="bt h"><x-ico n="ok" />{{ __('Mark as settled') }}</button></div></form></x-panel>
