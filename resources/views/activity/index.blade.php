@php
    use App\Support\Trail;
    use App\Support\TrailList;
    $areas = Trail::areas();
    $aktif = count(array_filter([$f['user'], $f['area'], $f['days'] !== '7']));
    $q = array_filter(['days' => $f['days'], 'user' => $f['user'], 'area' => $f['area'], 'search' => $f['search'], 'on' => $f['on'] ? implode('.', $f['on']) : null]);
    $hari = fn ($d) => $d->isToday() ? __('Today') : ($d->isYesterday() ? __('Yesterday') : $d->copy()->locale(app()->getLocale())->translatedFormat($d->isCurrentYear() || $d->diffInDays(today()) < 60 ? 'l, j F' : 'l, j F Y'));
@endphp
<x-layout :title="__('Activity log')" at="activity">
<section class="kd ak-a">
    @if ($f['on'])
    <div class="ak-f"><span>{{ __('Changes to :p', ['p' => $any ?? __('this product')]) }}</span><a class="bt" href="{{ route('activity') }}"><x-ico n="semula" />{{ __('Show everything') }}</a></div>
    @else
    <form class="cari-baris tapis" action="{{ route('activity') }}" role="search">
        <label class="cari"><x-ico n="cari" /><span class="sr">{{ __('Search the log') }}</span><input type="search" name="search" value="{{ $f['search'] }}" placeholder="{{ __('Product, order or name') }}"></label>
        <button type="button" class="bt btn-tapis" data-buka-tapis aria-expanded="false" aria-controls="tapisan"><x-ico n="tapis" /><span>{{ __('Filter') }}</span>@if ($aktif)<em>{{ $aktif }}</em>@endif</button>
        <div class="tapisan" id="tapisan">
            <select name="days" aria-label="{{ __('Period') }}" data-hantar @class(['pilih' => $f['days'] !== '7'])>@foreach (['1' => __('Today'), '7' => __('Last 7 days'), '30' => __('Last 30 days'), '90' => __('Last 90 days')] as $v => $t)<option value="{{ $v }}" @selected($f['days'] === (string) $v)>{{ $t }}</option>@endforeach</select>
            <select name="user" aria-label="{{ __('Person') }}" data-hantar @class(['pilih' => $f['user']])><option value="">{{ __('Everyone') }}</option>@foreach ($people as $u)<option value="{{ $u->id }}" @selected($f['user'] === $u->id)>{{ $u->name }}</option>@endforeach</select>
            <select name="area" aria-label="{{ __('What changed') }}" data-hantar @class(['pilih' => $f['area']])><option value="">{{ __('All changes') }}</option>@foreach ($areas as $v => [$t])<option value="{{ $v }}" @selected($f['area'] === $v)>{{ $t }}</option>@endforeach</select>
            @if ($aktif || $f['search'] !== '')<a class="bt" href="{{ route('activity') }}"><x-ico n="semula" />{{ __('Reset') }}</a>@endif
        </div>
    </form>
    @endif
</section>
@forelse ($rows->getCollection()->groupBy(fn ($b) => $b->at->format('Y-m-d')) as $day)
<section class="kd ak-h">
    <h2>{{ $hari($day[0]->at) }}</h2>
    <ol>
    @foreach ($day as $b)
    @php([, $ikon, $w] = $areas[$b->area])
    @php($lagi = $b->n - TrailList::SHOW)
    @php($semua = route('activity.show', ['src' => $b->src, 'by' => $b->user_id, 'type' => $b->type ?: null, 'kind' => $b->kind, 'hour' => $b->h] + $q))
    <li>
        <span class="ak-m"><x-muka :u="$b->user" s="44" /><i class="{{ $w }}"><x-ico :n="$ikon" s="13" /></i></span>
        <div>
            <div class="ak-u"><strong>{{ $b->title }}@if ($b->n > 1)<em>{{ number_format($b->n) }}</em>@endif</strong><time datetime="{{ $b->at->toIso8601String() }}">{{ $b->at->format('H:i') }}</time></div>
            <p>{{ $b->user->name }}@if ($b->note), {{ $b->note }}@endif</p>
            @if ($b->src === 'order' && $b->n > 1)
            <div class="ak-o">@foreach ($b->items as $x)<a class="ln" href="{{ route('orders.show', $x->order_id) }}">#{{ $x->order->number }}</a>@endforeach @if ($lagi > 0)<a class="ln" href="{{ $semua }}">{{ __('and :n more', ['n' => number_format($lagi)]) }}</a>@endif</div>
            @else
            @foreach ($b->type === 'login' ? $b->items->unique(fn ($x) => $x->name.$x->ip) : $b->items as $x)<x-log-isi :x="$x" :src="$b->src" :nota="! $b->note" />@endforeach
 @if ($lagi > 0)<a class="ln ak-r" href="{{ $semua }}">{{ __('and :n more', ['n' => number_format($lagi)]) }}</a>@endif
            @endif
        </div>
    </li>
    @endforeach
    </ol>
</section>
@empty
<section class="kd kosong besar"><x-ico :n="$aktif || $f['search'] !== '' ? 'cari' : 'sejarah'" s="40" /><strong>{{ $aktif || $f['search'] !== '' ? __('Nothing matches in this period.') : __('No activity yet.') }}</strong><p>{{ $aktif || $f['search'] !== '' ? __('Try a longer period or another person.') : __('Changes to prices, stock, orders, staff and settings show up here with the name of who made them.') }}</p></section>
@endforelse
{{ $rows->links('pager') }}
</x-layout>
