<nav class="tabs" aria-label="{{ __('Reports') }}">@foreach (['summary' => __('Summary'), 'products' => __('Products'), 'dates' => __('By date')] + ($chats ? ['chats' => __('Buyer chats')] : []) as $k => $n)<a href="{{ route('reports', array_filter($period + ['tab' => $k === 'summary' ? null : $k])) }}" @if ($tab === $k) aria-current="page" @endif>{{ $n }}</a>@endforeach</nav>
<div class="tempoh">
    <form class="tapisan2" action="{{ route('reports') }}">@if ($tab !== 'summary')<input type="hidden" name="tab" value="{{ $tab }}">@endif
        <select name="range" data-hantar aria-label="{{ __('Period') }}">@foreach (['today' => __('Today'), '7' => __('Last 7 days'), '30' => __('Last 30 days'), 'month' => __('This month'), 'last' => __('Last month')] as $k => $n)<option value="{{ $k }}" @selected($range === (string) $k)>{{ $n }}</option>@endforeach @if ($range === 'custom')<option value="custom" selected disabled>{{ __('Chosen dates') }}</option>@endif</select></form>
    <button type="button" class="bt" data-buka="p-tarikh"><x-ico n="kalendar" /><span>{{ $a->eq($b) ? tarikh($a) : tarikh($a).' - '.tarikh($b) }}</span></button>
    <a class="bt eksp" href="{{ route('reports.csv', array_filter($period + ['tab' => $tab === 'summary' ? null : $tab, 'sort' => $tab === 'products' ? $sort : null])) }}"><x-ico n="turun" /><span>{{ __('Export') }}</span></a>
</div>
