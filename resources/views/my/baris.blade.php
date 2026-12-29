@foreach ($orders as $o)@php($i = $o->items->first())
<a class="odj" href="{{ route('my.show', $o) }}"><x-pic :p="$i?->product" :name="$i?->name ?? ''" s="48" />
    <span class="odj-n"><strong>{{ $o->name }}</strong><small>#{{ $o->number }}, {{ tarikh($o->created_at) }}</small></span>
    <span class="odj-b"><span>{{ $i?->name }} x {{ $i?->qty }}</span><small>{{ $o->items->count() > 1 ? trans_choice('and :n more product|and :n more products', $o->items->count() - 1, ['n' => $o->items->count() - 1]) : ($i?->variant ?: $i?->sku) }}</small></span>
    <span class="odj-s"><span class="st o-{{ $o->hold ? 'hold' : $o->status }}">{{ $o->hold ? \App\Models\Order::holdNames()[$o->hold] : $o->statusName() }}</span></span>
    <strong class="odj-r">{{ rm($o->total) }}</strong></a>
@endforeach
