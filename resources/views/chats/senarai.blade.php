@php($q = array_filter(['shop' => $shop, 'search' => $search]))
<div data-ch-senarai>
<nav class="tabs" aria-label="{{ __('Buyer chats') }}"><a href="{{ route('chats', ['show' => 'wait'] + $q) }}" @if ($show === 'wait') aria-current="page" @endif>{{ __('Need reply') }}<em>{{ number_format($wait) }}</em></a><a href="{{ route('chats', ['show' => 'all'] + $q) }}" @if ($show === 'all') aria-current="page" @endif>{{ __('All') }}</a></nav>
@forelse ($rows as $c)
@if ($loop->first)<ul class="ch-l">@endif
    <li><a href="{{ route('chats.show', [$c] + $keep + ['show' => $show]) }}" @class(['baru' => $c->unread]) @if ($chat?->is($c)) aria-current="true" @endif>
        @include('chats.muka', ['s' => 44])
        <span class="ch-n"><strong>{{ $c->name }}</strong><span>@if ($c->last && $c->last->from !== 'buyer' && $c->last->from !== 'system'){{ __('You') }}: @endif{{ $c->last ? Str::limit(Str::squish($c->last->brief($c->shop->info()['name'])), 120) : '' }}</span></span>
        <span class="ch-w"><time>{{ $c->last_at?->isToday() ? $c->last_at->format('H:i') : ($c->last_at ? tarikh($c->last_at) : '') }}</time>@if ($c->unread)<b aria-label="{{ trans_choice(':n new message|:n new messages', $c->unread, ['n' => $c->unread]) }}">{{ $c->unread > 9 ? '9+' : $c->unread }}</b>@endif</span>
        @if ($t = $c->waited())<span @class(['ch-t', 'lewat' => $c->late()])>{{ __('Waiting :t', ['t' => $t]) }}</span>@endif
    </a></li>
@if ($loop->last)</ul>@endif
@empty
<div class="kosong"><x-ico :n="$search !== '' ? 'cari' : 'chat'" s="36" /><strong>{{ $search !== '' ? __('No chats match.') : ($show === 'wait' ? __('Every buyer has been answered.') : __('No chats yet.')) }}</strong><p>{{ $search !== '' ? __('Try the buyer name, a word from the chat or the order number.') : ($show === 'wait' ? __('New questions show up here.') : __('Messages from buyers show up here within a minute.')) }}</p></div>
@endforelse
{{ $rows->links('pager') }}
</div>
