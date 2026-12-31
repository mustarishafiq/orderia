@php($mp = $chat->shop->info()['name'])
<div class="ch-b" data-ch-isi>
    @if ($more)<a class="bt" href="{{ route('chats.show', [$chat] + $keep + ['last' => $more]) }}"><x-ico n="atas" />{{ __('Earlier messages') }}</a>@endif
    @forelse ($talk as $m)
    @if ($loop->first || ! $m->sent_at->isSameDay($talk[$loop->index - 1]->sent_at))<p class="ch-h">{{ $m->sent_at->isToday() ? __('Today') : ($m->sent_at->isYesterday() ? __('Yesterday') : tarikh($m->sent_at)) }}</p>@endif
    @php($milik = in_array($m->from, ['shop', 'auto'], true))
    @if ($m->from === 'system')<p class="ch-s">{{ $m->brief($mp) }}</p>
    @else
    <div @class(['ch-g', 'kita' => $milik, 'gagal' => in_array($m->status, ['failed', 'blocked'], true)])>
        <div class="ch-k k-{{ $m->kind }}">
            @if ($m->kind === 'image' || ($m->kind === 'sticker' && $m->url))
            @php($src = $m->ref ? gambar($m->ref) : $m->url)
            @if ($src)<a href="{{ $src }}" target="_blank" rel="noopener noreferrer" aria-label="{{ __('Open photo') }}"><img src="{{ $src }}" alt="{{ __('Photo') }}" loading="lazy" referrerpolicy="no-referrer"></a>@else<span class="ch-i"><x-ico n="foto" />{{ __('Photo') }}</span>@endif
            @if ($m->text)<p>{{ $m->text }}</p>@endif
            @elseif ($m->kind === 'video' && $m->url)<a class="ch-i" href="{{ $m->url }}" target="_blank" rel="noopener noreferrer"><x-ico n="main" />{{ __('Open video') }}</a>
            @elseif ($m->kind === 'order')
            @php($o = $cards['order'][$m->ref] ?? null)
            @if ($o)<a class="ch-i" href="{{ route('orders.show', $o) }}"><x-ico n="order" /><span><strong>{{ __('Order #:n', ['n' => $o->number]) }}</strong><small>{{ $o->hold ? \App\Models\Order::holdNames()[$o->hold] : $o->statusName() }}, {{ rm($o->total) }}</small></span></a>@else<span class="ch-i"><x-ico n="order" /><span><strong>{{ __('Order :n', ['n' => $m->ref]) }}</strong><small>{{ __('Not in Orderia') }}</small></span></span>@endif
            @if ($m->text)<p>{{ $m->text }}</p>@endif
            @elseif ($m->kind === 'product')<span class="ch-i"><x-ico n="kotak" /><span><strong>{{ $cards['product'][$m->ref]->name ?? __('Product card') }}</strong><small>{{ __('Product') }}</small></span></span>
            @elseif ($m->kind === 'text')<p>{{ $m->text }}</p>
            @else<p class="ch-x">{{ $m->brief($mp) }}</p>@endif
        </div>
        <small>{{ $m->sent_at->format('H:i') }}@if ($m->from === 'auto'), {{ __('automatic') }}@elseif ($m->user), {{ $m->user->name }}@endif @if ($m->status === 'sending'), {{ __('sending') }}@endif</small>
        @if ($m->status === 'failed')<div class="ch-e"><span>{{ $m->error }}</span><form method="post" action="{{ route('chats.again', [$chat, $m]) }}" data-ch-hantar>@csrf<button class="bt"><x-ico n="semula" />{{ __('Send again') }}</button></form></div>
        @elseif ($m->status === 'blocked')<div class="ch-e"><span>{{ __(':m did not show this to the buyer: :why', ['m' => $mp, 'why' => $m->error]) }}</span></div>@endif
    </div>
    @endif
    @empty
    <div class="kosong"><x-ico n="chat" s="36" /><strong>{{ __('No messages yet.') }}</strong><p>{{ __('Write the first message below.') }}</p></div>
    @endforelse
</div>
