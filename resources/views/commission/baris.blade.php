@foreach ($orders as $o)@php([$ks, $kw] = \App\Support\Commission::state($o))
<div class="tb tb-ko"><span class="od2"><a class="ln" href="{{ route('orders.show', $o) }}">#{{ $o->number }}</a><span>{{ $o->name }}</span></span><span class="ko-t kelabu">{{ tarikh($o->created_at) }}</span><span class="ko-j"><small class="lb">{{ __('Products') }}</small> {{ rm($o->subtotal - $o->discount) }}</span><span class="ko-s"><span class="st {{ $kw }}">{{ $ks }}</span></span><strong class="tr">{{ rm(($baki ?? false) ? $o->commissionDue() : $o->commissionNow()) }}</strong></div>
@endforeach
