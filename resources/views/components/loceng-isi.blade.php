@props(['b'])
@php($rows = $b->rows())
<div data-loceng-isi data-tanda="{{ $b->marks() }}">
@if ($rows->isEmpty())
<p class="kosong"><x-ico n="ok" s="30" />{{ __('All clear. Nothing needs your attention.') }}</p>
@else
@foreach ([[false, __('Needs action')], [true, __('Last 24 hours')]] as [$past, $t])@php($ada = $rows->where('past', $past))
@if ($ada->isNotEmpty())<section><h3>{{ $t }}</h3><ul>
    @foreach ($ada as $x)<li><a @class(['lc-r', 'baru' => $x['new']]) href="{{ $x['url'] }}">@if ($x['mark'])<x-tanda :c="$x['mark']" s="44" />@else<i class="ikon-g w-{{ $x['tone'] }}"><x-ico :n="$x['icon']" s="21" /></i>@endif<span><strong>{{ $x['title'] }}</strong>@if ($t = implode(', ', array_filter([$x['text'], $x['past'] ? $x['at']->copy()->locale(app()->getLocale())->diffForHumans() : null])))<small>{{ $t }}</small>@endif</span>@if ($x['new'])<em>{{ __('Unread') }}</em>@endif</a></li>
    @endforeach
</ul></section>@endif
@endforeach
@endif
</div>
