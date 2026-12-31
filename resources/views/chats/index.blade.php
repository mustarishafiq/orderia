@php
    $boleh = $chat?->can();
    $tutup = $boleh ? $chat->until() : null;
    $rosak = $shops->filter(fn ($s) => $s->chat_error || $s->broken_at);
    $terbaru = $orders->first();
@endphp
<x-layout :title="__('Buyer chats')" at="chats" :back="$chat ? route('chats', $keep) : null">
@if ($shops->isEmpty() && ! $wa)
<section class="kd"><div class="kosong besar"><x-ico n="chat" s="44" /><strong>{{ __('Answer every buyer from one place') }}</strong><p>{{ __('Connect a Shopee, TikTok Shop or Lazada shop, or your WhatsApp number. The chats then come in by themselves.') }}</p>@can('admin')<a class="bt h" href="{{ route('market') }}"><x-ico n="kedai" />{{ __('Connect a shop') }}</a> <a class="bt" href="{{ route('notices') }}"><x-ico n="wa" />{{ __('Connect WhatsApp') }}</a>@endcan</div></section>
@else
@if ($rosak->isNotEmpty())
<section class="kd ch-r"><x-ico n="amaran" s="22" /><div>@foreach ($rosak as $s)<p><strong>{{ $s->name }} ({{ $s->info()['name'] }})</strong> {{ $s->broken_at ? __('This shop is disconnected, so its chats have stopped.') : $s->chat_error }}</p>@endforeach</div>
    @if ($rosak->every(fn ($s) => $s->broken_at))@can('admin')<a class="bt" href="{{ route('market') }}"><x-ico n="sambung" />{{ __('Connect again') }}</a>@endcan @else<form method="post" action="{{ route('chats.refresh') }}">@csrf<button class="bt"><x-ico n="semula" />{{ __('Try again') }}</button></form>@endif</section>
@endif
@if ($wa && ! $wa->hears())
<section class="kd ch-r"><x-ico n="amaran" s="22" /><div><p><strong>WhatsApp</strong> {{ $wa->works() ? __('Replies from buyers cannot come in until Meta knows the address of this inbox.') : __('Disconnected, so replies cannot be sent.') }}</p></div>
    @can('admin')<a class="bt" href="{{ route('notices') }}"><x-ico n="sambung" />{{ $wa->works() ? __('Set it up') : __('Connect again') }}</a>@endcan</section>
@endif
<div @class(['cht', 'buka-c' => $chat]) data-boleh="{{ $chat?->state() }}" data-chat="{{ $chat ? route('chats.show', [$chat] + $keep + array_filter(['last' => request()->integer('last')])) : route('chats', $keep) }}">
    <section class="kd ch-a">
        <form class="ch-c" method="get" action="{{ route('chats') }}"><input type="hidden" name="show" value="all"><label class="cari"><x-ico n="cari" /><span class="sr">{{ __('Search') }}</span><input type="search" name="search" value="{{ $search }}" placeholder="{{ __('Search chats') }}"></label>
            @if ($shops->count() + ($wa ? 1 : 0) > 1)<select name="shop" data-hantar aria-label="{{ __('Shop') }}"><option value="">{{ __('All shops') }}</option>@foreach ($shops as $s)<option value="{{ $s->id }}" @selected($shop === $s->id)>{{ $shops->where('market', $s->market)->count() > 1 ? $s->info()['name'].', '.$s->name : $s->info()['name'] }}</option>@endforeach @if ($wa)<option value="wa" @selected($shop === 'wa')>WhatsApp</option>@endif</select>@endif</form>
        @include('chats.senarai')
    </section>
    <section class="kd ch-v">
        @if ($chat)
        <header>@include('chats.muka', ['c' => $chat, 's' => 42])<div><h2>{{ $chat->name }}</h2><p class="kelabu">{{ ! $chat->byWa() ? $chat->info()['name'].', '.$chat->shop->name : ($chat->phone ? nomborTelefon($chat->phone) : __('Number hidden')) }}</p></div>
            <form method="post" action="{{ route('chats.done', $chat) }}" data-ch-selesai @if (! $chat->waiting_at) hidden @endif>@csrf<input type="hidden" name="on" value="1"><button class="bt" title="{{ __('No answer needed') }}"><x-ico n="ok" /><span>{{ __('Done') }}</span></button></form>
            <button type="button" class="bt ch-j" data-buka="p-pembeli"><x-ico n="order" /><span>{{ __('Details') }}</span></button></header>
        @include('chats.cakap')
        @include('chats.pegang')
        @if ($boleh)
        @if ($tutup?->lt(now()->addHours(6)))<p class="ch-had"><x-ico n="jam" s="16" />{{ __('WhatsApp closes this chat at :t if the buyer does not write again.', ['t' => $tutup->format('H:i')]) }}</p>@endif
        <form class="ch-f" method="post" action="{{ route('chats.reply', $chat) }}" enctype="multipart/form-data" data-ch-tulis>@csrf<input type="hidden" name="token" value="{{ Str::uuid() }}">
            <div class="ch-g2" data-ch-foto hidden><img alt=""><span>{{ __('This photo will be sent') }}</span><button type="button" class="bulat" aria-label="{{ __('Remove photo') }}"><x-ico n="silang" s="18" /></button></div>
            <button type="button" class="bulat" data-buka="p-cepat" aria-label="{{ __('Quick replies') }}" title="{{ __('Quick replies') }}"><x-ico n="petir" s="22" /></button>
            <label class="bulat" title="{{ __('Send a photo') }}"><x-ico n="foto" s="22" /><span class="sr">{{ __('Send a photo') }}</span><input class="sr" type="file" name="photo" accept="image/jpeg,image/png,image/webp"></label>
            <textarea name="text" rows="1" maxlength="{{ \App\Support\ChatDesk::MAX }}" placeholder="{{ __('Write an answer') }}" aria-label="{{ __('Write an answer') }}">{{ old('text') }}</textarea>
            <button class="bt h" aria-label="{{ __('Send') }}"><x-ico n="hantar" /><span>{{ __('Send') }}</span></button></form>
        @elseif ($chat->byWa() && $chat->works())
        @php($henti = \App\Support\WaDesk::stopped($chat))
        <div class="ch-tutup"><p>{{ $henti ? __('This buyer asked for no more messages. You can answer once they write again.') : ($chat->asked_at ? __('More than 24 hours have passed, so WhatsApp only allows a message Meta has approved.') : __('WhatsApp only allows a message Meta has approved until this buyer writes.')) }}</p>
            @if (! $henti)<form method="post" action="{{ route('chats.reply', $chat) }}" data-ch-hantar>@csrf<input type="hidden" name="token" value="{{ Str::uuid() }}"><button class="bt h" name="ask" value="reply"><x-ico n="hantar" />{{ __('Ask buyer to reply') }}</button></form>@endif</div>
        @else<p class="nota-kos ch-tak"><x-ico n="amaran" s="18" /><span>{{ $chat->works() ? __(':m has closed this chat. You can only answer after the buyer writes again.', ['m' => $chat->info()['name']]) : __('This shop is disconnected. Connect it again to answer.') }}</span></p>@endif
        @else
        <div class="kosong besar"><x-ico n="chat" s="44" /><strong>{{ __('Choose a chat') }}</strong>@if ($show === 'wait')<p>{{ __('The buyer who has waited longest is at the top.') }}</p>@endif</div>
        @endif
    </section>
    @if ($chat)<aside class="kd ch-d" aria-label="{{ __('Chat details') }}">@include('chats.pembeli')</aside>@endif
</div>
@if ($staff->count() > 1)
@php($beban = \App\Support\ChatShare::load())
@php($pilih = \App\Support\ChatShare::picked(auth()->user()->team))
<x-panel id="p-agih" :title="__('Who answers chats')">
    <form method="post" action="{{ route('chats.staff') }}" id="b-agih">@csrf @method('put')
        @can('admin')<p class="kelabu">{{ __('New chats are shared evenly between the ticked staff. If nobody is ticked, whoever answers first keeps the chat.') }}</p>@endcan
        <ul class="ch-ag">@foreach ($staff as $u)<li><label>@can('admin')<input type="checkbox" name="staff[]" value="{{ $u->id }}" @checked(in_array($u->id, $pilih, true))>@endcan<x-muka :u="$u" s="38" /><span><strong>{{ $u->name }}</strong><small>{{ in_array($u->id, $pilih, true) ? __('Gets new chats') : $u->roleName() }}</small></span></label><a class="ln" href="{{ route('chats', ['show' => 'mine', 'who' => $u->id]) }}">{{ trans_choice(':n waiting|:n waiting', $beban[$u->id] ?? 0, ['n' => $beban[$u->id] ?? 0]) }}</a></li>@endforeach
            @if ($beban[0] ?? 0)<li><label>@can('admin')<i class="ch-xt"></i>@endcan<span class="muka ch-xm" style="--s: 38px"><x-ico n="orang" s="20" /></span><span><strong>{{ __('No holder') }}</strong><small>{{ __('Waiting for someone to answer') }}</small></span></label><a class="ln" href="{{ route('chats', ['show' => 'mine', 'who' => 'none']) }}">{{ trans_choice(':n waiting|:n waiting', $beban[0], ['n' => $beban[0]]) }}</a></li>@endif</ul></form>
    @can('admin')<div class="panel-bawah"><button class="bt h" form="b-agih"><x-ico n="ok" />{{ __('Save') }}</button></div>@endcan
</x-panel>
@endif
@if ($chat)
<x-panel id="p-pembeli" :title="__('Chat details')">@include('chats.pembeli')</x-panel>
<x-panel id="p-nota" :title="__('Note for staff')">
    <form method="post" action="{{ route('chats.note', $chat) }}" id="b-nota" data-ch-hantar data-kosongkan>@csrf<input type="hidden" name="token" value="{{ Str::uuid() }}">
        <label class="md">{{ __('Note') }}<textarea name="note" rows="4" maxlength="2000" required placeholder="{{ __('Example: Promised a new jar, send tomorrow') }}"></textarea></label>
        @if ($staff->count() > 1)<label class="md jarak-a"><span>{{ __('Give this chat to') }} <small>{{ __('(optional)') }}</small></span><select name="user"><option value="">{{ __('Leave as it is') }}</option>@foreach ($staff as $u)<option value="{{ $u->id }}">{{ $u->id === auth()->id() ? Str::before($u->name, ' ').' ('.__('you').')' : $u->name }}</option>@endforeach</select></label>@endif
        <p class="kelabu jarak-a">{{ __('Only staff see this. It is never sent to the buyer.') }}</p></form>
    <div class="panel-bawah"><button class="bt h" form="b-nota"><x-ico n="ok" />{{ __('Save note') }}</button></div>
</x-panel>
@if ($boleh)
<x-panel id="p-cepat" :title="__('Quick replies')">
    @forelse ($replies as $x)@if ($loop->first)<ul class="ch-q">@endif<li><button type="button" data-ch-isi-teks="{{ $x->filled($chat, $terbaru) }}"><strong>{{ $x->title }}</strong><span>{{ $x->filled($chat, $terbaru) }}</span></button><button type="button" class="bulat" data-ch-ubah="{{ route('chats.replies.save', $x) }}" data-tajuk="{{ $x->title }}" data-teks="{{ $x->text }}" aria-label="{{ __('Edit :n', ['n' => $x->title]) }}"><x-ico n="ubah" s="19" /></button></li>@if ($loop->last)</ul>@endif
    @empty<div class="kosong"><x-ico n="petir" s="34" /><strong>{{ __('No quick replies yet') }}</strong><p>{{ __('Save the answers you type every day, such as when parcels go out.') }}</p></div>@endforelse
    <div class="panel-bawah"><button type="button" class="bt h" data-ch-ubah="{{ route('chats.replies') }}" data-tajuk="" data-teks=""><x-ico n="tambah" />{{ __('New quick reply') }}</button></div>
</x-panel>
<x-panel id="p-cepat-ubah" :title="__('Quick reply')">
    <form method="post" action="{{ route('chats.replies') }}" id="b-cepat">@csrf<input type="hidden" name="_method" value="post">
        <label class="md">{{ __('Name') }}<input name="title" maxlength="40" required placeholder="{{ __('Example: When it ships') }}"></label>
        <label class="md">{{ __('Reply text') }}<textarea name="text" rows="5" maxlength="1000" required></textarea></label>
        <p class="kelabu">{{ __('{name}, {order} and {tracking} are filled in from the chat and the latest order.') }}</p></form>
    <form method="post" id="b-cepat-buang">@csrf @method('delete')</form>
    <div class="panel-bawah"><button class="bt x" form="b-cepat-buang" data-ch-buang><x-ico n="silang" />{{ __('Delete') }}</button><button class="bt h" form="b-cepat"><x-ico n="ok" />{{ __('Save') }}</button></div>
</x-panel>
@endif
@endif
@endif
</x-layout>
