@php($mp = $chat->info()['name'])
<div class="ch-b" data-ch-isi>
    @if ($more)<a class="bt" href="{{ route('chats.show', [$chat] + $keep + ['last' => $more]) }}"><x-ico n="atas" />{{ __('Earlier messages') }}</a>@endif
    @forelse ($talk as $m)
    @if ($loop->first || ! $m->sent_at->isSameDay($talk[$loop->index - 1]->sent_at))<p class="ch-h">{{ $m->sent_at->isToday() ? __('Today') : ($m->sent_at->isYesterday() ? __('Yesterday') : tarikh($m->sent_at)) }}</p>@endif
    @php($milik = in_array($m->from, ['shop', 'auto'], true))
    @if ($m->kind === 'give')<p class="ch-s">{{ ! $m->ref ? __(':a no longer handles this chat', ['a' => $names[$m->user_id] ?? '-']) : ((int) $m->ref === $m->user_id ? __(':a took this chat', ['a' => $names[$m->user_id] ?? '-']) : __(':a gave this chat to :b', ['a' => $names[$m->user_id] ?? '-', 'b' => $names[(int) $m->ref] ?? '-'])) }}</p>
    @elseif ($m->kind === 'done')<p class="ch-s">{{ __(':a marked this chat as done', ['a' => $names[$m->user_id] ?? '-']) }}</p>
    @elseif ($m->from === 'note')<div class="ch-nt"><x-ico n="nota" s="18" /><div><p>{{ $m->text }}</p><small>{{ __('Note by :n, :t. The buyer cannot see it.', ['n' => $names[$m->user_id] ?? '-', 't' => $m->sent_at->format('H:i')]) }}</small></div>@if ($m->user_id === auth()->id() || Gate::check('admin'))<form method="post" action="{{ route('chats.unnote', [$chat, $m]) }}" data-ch-hantar>@csrf @method('delete')<button class="bulat" aria-label="{{ __('Delete note') }}" title="{{ __('Delete note') }}"><x-ico n="silang" s="17" /></button></form>@endif</div>
    @elseif ($m->from === 'system')<p class="ch-s">{{ $m->brief($mp) }}</p>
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
            @elseif ($m->kind === 'audio' && $m->ref)<audio controls preload="metadata" src="{{ route('chats.file', [$chat, $m]) }}"></audio>
            @elseif ($m->kind === 'video' && $m->ref)<video controls preload="metadata" src="{{ route('chats.file', [$chat, $m]) }}"></video>@if ($m->text)<p>{{ $m->text }}</p>@endif
            @elseif ($m->kind === 'file' && $m->ref)<a class="ch-i" href="{{ route('chats.file', [$chat, $m]) }}" target="_blank" rel="noopener"><x-ico n="nota" /><span><strong>{{ $m->title ?: __('File') }}</strong><small>{{ $m->mime === 'application/pdf' ? 'PDF' : __('Download') }}</small></span></a>@if ($m->text)<p>{{ $m->text }}</p>@endif
            @elseif ($m->kind === 'place')<a class="ch-i" href="{{ $m->url }}" target="_blank" rel="noopener noreferrer"><x-ico n="pin" /><span><strong>{{ $m->title ?: __('Location') }}</strong><small>{{ $m->text ?: __('Open the map') }}</small></span></a>
            @elseif (in_array($m->kind, ['video', 'audio', 'file'], true))<span class="ch-i"><x-ico n="{{ ['video' => 'main', 'audio' => 'main', 'file' => 'nota'][$m->kind] }}" />{{ $m->brief($mp) }}</span>
            @elseif (in_array($m->kind, ['text', 'ask', 'phone'], true))<p>{{ $m->text }}</p>
            @else<p class="ch-x">{{ $m->brief($mp) }}</p>@endif
        </div>
        <small>{{ implode(', ', array_filter([$m->sent_at->format('H:i'), $m->from === 'auto' ? __('automatic') : $m->user?->name, $m->status === 'sending' ? __('sending') : ($milik && $m->step > 1 ? ($m->step > 2 ? __('read') : __('arrived')) : null)])) }}</small>
        @if ($m->media)<div class="ch-e"><span>{{ $m->tries < 6 && ! $m->error ? __('Getting this from WhatsApp') : ($m->error ?: __('This could not be fetched from WhatsApp.')) }}</span>@if ($m->error)<form method="post" action="{{ route('chats.fetch', [$chat, $m]) }}" data-ch-hantar>@csrf<button class="bt"><x-ico n="semula" />{{ __('Try again') }}</button></form>@endif</div>@endif
        @if ($m->status === 'failed')<div class="ch-e"><span>{{ $m->error }}</span>@if ($m->from === 'shop')<form method="post" action="{{ route('chats.again', [$chat, $m]) }}" data-ch-hantar>@csrf<button class="bt"><x-ico n="semula" />{{ __('Send again') }}</button></form>@endif</div>
        @elseif ($m->status === 'blocked')<div class="ch-e"><span>{{ __(':m did not show this to the buyer: :why', ['m' => $mp, 'why' => $m->error]) }}</span></div>@endif
    </div>
    @endif
    @empty
    <div class="kosong"><x-ico n="chat" s="36" /><strong>{{ __('No messages yet.') }}</strong><p>{{ __('Write the first message below.') }}</p></div>
    @endforelse
</div>
