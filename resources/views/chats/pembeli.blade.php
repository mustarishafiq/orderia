<div data-ch-order>
@forelse ($orders as $o)
@if ($loop->first)<div class="ch-o">@endif
<article>
    <a class="du" href="{{ route('orders.show', $o) }}"><strong class="ln">#{{ $o->number }}</strong><span class="st o-{{ $o->hold ? 'hold' : $o->status }}">{{ $o->hold ? \App\Models\Order::holdNames()[$o->hold] : $o->statusName() }}</span></a>
    @foreach ($o->items->take(3) as $i)<div class="ch-p"><x-pic :p="$i->product" :name="$i->name" s="38" /><span>{{ $i->name }}<small>{{ $i->qty }} x {{ rm($i->price) }}</small></span></div>@endforeach
    @if ($o->items->count() > 3)<p class="kelabu">{{ __('and :n more', ['n' => $o->items->count() - 3]) }}</p>@endif
    <dl class="butir"><dt>{{ $chat->shop->info()['name'] }}</dt><dd>{{ $o->ext }}</dd><dt>{{ __('Total') }}</dt><dd>{{ rm($o->total) }}</dd><dt>{{ __('Date') }}</dt><dd>{{ bila($o->created_at) }}</dd><dt>{{ __('Tracking') }}</dt><dd>{{ $o->tracking ?: '-' }}</dd></dl>
    @if ($chat->open && $chat->shop->works())<form method="post" action="{{ route('chats.reply', $chat) }}" data-ch-hantar>@csrf<input type="hidden" name="token" value="{{ Str::uuid() }}"><button class="bt" name="order" value="{{ $o->id }}"><x-ico n="hantar" />{{ __('Send order card') }}</button></form>@endif
</article>
@if ($loop->last)</div>@endif
@empty
<div class="kosong"><x-ico n="order" s="34" /><strong>{{ __('No orders found') }}</strong><p>{{ __('This buyer has not ordered yet, or the marketplace does not say who they are.') }}</p></div>
@endforelse
</div>
