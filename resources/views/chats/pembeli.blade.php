<div data-ch-order>
<div class="ch-ur">@if ($staff->count() > 1)<form method="post" action="{{ route('chats.hold', $chat) }}" data-ch-hantar>@csrf<label class="md">{{ __('Handled by') }}<select name="user" data-hantar><option value="">{{ __('Nobody yet') }}</option>@foreach ($staff as $u)<option value="{{ $u->id }}" @selected($chat->user_id === $u->id)>{{ $u->id === auth()->id() ? Str::before($u->name, ' ').' ('.__('you').')' : $u->name }}</option>@endforeach</select></label></form>@endif
    <button type="button" class="bt" data-buka="p-nota"><x-ico n="nota" />{{ __('Note') }}</button></div>
<h2>{{ __('Orders from this buyer') }}</h2>
@php($baru = $chat->byWa() ? route('orders.create', ['chat' => $chat->id]) : null)
@forelse ($orders as $o)
@if ($loop->first)<div class="ch-o">@endif
<article>
    <a class="du" href="{{ route('orders.show', $o) }}"><strong class="ln">#{{ $o->number }}</strong><span class="st o-{{ $o->hold ? 'hold' : $o->status }}">{{ $o->hold ? \App\Models\Order::holdNames()[$o->hold] : $o->statusName() }}</span></a>
    @foreach ($o->items->take(3) as $i)<div class="ch-p"><x-pic :p="$i->product" :name="$i->name" s="38" /><span>{{ $i->name }}<small>{{ $i->qty }} x {{ rm($i->price) }}</small></span></div>@endforeach
    @if ($o->items->count() > 3)<p class="kelabu">{{ __('and :n more', ['n' => $o->items->count() - 3]) }}</p>@endif
    <dl class="butir">@if (! $chat->byWa())<dt>{{ $chat->info()['name'] }}</dt><dd>{{ $o->ext }}</dd>@endif<dt>{{ __('Total') }}</dt><dd>{{ rm($o->total) }}</dd><dt>{{ __('Date') }}</dt><dd>{{ bila($o->created_at) }}</dd><dt>{{ __('Tracking') }}</dt><dd>{{ $o->tracking ?: '-' }}</dd></dl>
    @if ($chat->can() && $chat->byWa())<button type="button" class="bt" data-ch-isi-teks="{{ \App\Support\WaDesk::about($o) }}"><x-ico n="nota" />{{ __('Write order details') }}</button>
    @elseif ($chat->can())<form method="post" action="{{ route('chats.reply', $chat) }}" data-ch-hantar>@csrf<input type="hidden" name="token" value="{{ Str::uuid() }}"><button class="bt" name="order" value="{{ $o->id }}"><x-ico n="hantar" />{{ __('Send order card') }}</button></form>@endif
</article>
@if ($loop->last)</div>@if ($baru)<a class="bt ch-baru" href="{{ $baru }}"><x-ico n="tambah" />{{ __('New order') }}</a>@endif @endif
@empty
<div class="kosong"><x-ico n="order" s="34" /><strong>{{ __('No orders found') }}</strong><p>{{ ! $chat->byWa() ? __('This buyer has not ordered yet, or the marketplace does not say who they are.') : ($chat->phone ? __('No order uses this phone number yet.') : __('WhatsApp hides the phone number of this buyer.')) }}</p>
    @if ($chat->byWa())<div class="ch-dua">@if (! $chat->phone && $chat->can())<form method="post" action="{{ route('chats.reply', $chat) }}" data-ch-hantar>@csrf<input type="hidden" name="token" value="{{ Str::uuid() }}"><button class="bt" name="ask" value="phone"><x-ico n="telefon" />{{ __('Ask for the number') }}</button></form>@endif<a class="bt" href="{{ $baru }}"><x-ico n="tambah" />{{ __('New order') }}</a></div>@endif</div>
@endforelse
</div>
