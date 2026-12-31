@php
    $q = array_filter(['shop' => $shop, 'search' => $search]);
    $ramai = $staff->count() > 1;
    $saya = $who === auth()->id();
@endphp
<div data-ch-senarai>
<div class="ch-tb"><nav class="tabs" aria-label="{{ __('Buyer chats') }}"><a href="{{ route('chats', ['show' => 'wait'] + $q) }}" @if ($show === 'wait') aria-current="page" @endif>{{ __('Need reply') }}<em>{{ number_format($wait) }}</em></a>@if ($ramai)<a href="{{ route('chats', ['show' => 'mine'] + ($saya ? [] : ['who' => $who]) + $q) }}" @if ($show === 'mine') aria-current="page" @endif><span>{{ $saya ? __('Mine') : ($who === 'none' ? __('No holder') : Str::before($staff[$who]->name, ' ')) }}</span>@if ($held)<em>{{ number_format($held) }}</em>@endif</a>@endif<a href="{{ route('chats', ['show' => 'all'] + $q) }}" @if ($show === 'all') aria-current="page" @endif>{{ __('All') }}</a></nav>@if ($ramai)<button type="button" class="bulat" data-buka="p-agih" aria-label="{{ __('Who answers chats') }}" title="{{ __('Who answers chats') }}"><x-ico n="orang" s="21" /></button>@endif</div>
@if (! $jam->open())<p class="ch-wk"><x-ico n="bulan" s="16" /><span>{{ $jam->now() }}</span></p>@endif
@forelse ($rows as $c)
@if ($loop->first)<ul class="ch-l">@endif
    <li><a href="{{ route('chats.show', [$c] + $keep + ['show' => $show]) }}" @class(['baru' => $c->unread]) @if ($chat?->is($c)) aria-current="true" @endif>
        @include('chats.muka', ['s' => 44])
        <span class="ch-n"><strong>{{ $c->name }}</strong><span>@if ($c->last && $c->last->from !== 'buyer' && $c->last->from !== 'system'){{ __('You') }}: @endif{{ $c->last ? Str::limit(Str::squish($c->last->brief($c->info()['name'])), 120) : '' }}</span></span>
        <span class="ch-w"><time>{{ $c->last_at?->isToday() ? $c->last_at->format('H:i') : ($c->last_at ? tarikh($c->last_at) : '') }}</time>@if ($c->unread)<b aria-label="{{ trans_choice(':n new message|:n new messages', $c->unread, ['n' => $c->unread]) }}">{{ $c->unread > 9 ? '9+' : $c->unread }}</b>@endif</span>
        @php($t = $c->waited($jam))
        @if ($t || ($ramai && $c->user))<span class="ch-t">@if ($t)<span @class(['lewat' => $c->late($jam), 'esok' => ! $jam->open() && $t === __('Asked after hours')])>{{ $t }}</span>@endif @if ($ramai && $c->user)<span class="ch-pm" title="{{ __('Handled by :n', ['n' => $c->user->name]) }}"><x-muka :u="$c->user" s="20" />{{ $c->user_id === auth()->id() ? __('You') : Str::before($c->user->name, ' ') }}</span>@endif</span>@endif
    </a></li>
@if ($loop->last)</ul>@endif
@empty
<div class="kosong"><x-ico :n="$search !== '' ? 'cari' : 'chat'" s="36" /><strong>{{ $search !== '' ? __('No chats match.') : ['wait' => __('Every buyer has been answered.'), 'mine' => $saya ? __('You have no chats.') : __('No chats here.')][$show] ?? __('No chats yet.') }}</strong><p>{{ $search !== '' ? __('Try the buyer name, a word from the chat or the order number.') : ['wait' => __('New questions show up here.'), 'mine' => $saya ? __('Chats you answer first, or that someone gives you, show up here.') : __('Chats held by others are under All.')][$show] ?? __('Messages from buyers show up here within a minute.') }}</p></div>
@endforelse
{{ $rows->links('pager') }}
</div>
