{{-- Satu bahagian untuk setiap kumpulan, bilangan di kanan. Ikon hanya pada tajuk kumpulan. --}}
@props(['b'])
@php
    $rows = $b->rows();
    [$masuk, $kerja] = $rows->partition('past');
    $tajuk = ['order' => ['order', 'ka'], 'stock' => ['kotak', 'kb'], 'money' => ['duit', 'kg'], 'link' => ['sambung', 'kc']];
    $bagi = $kerja->groupBy('group')->map(fn ($x, $g) => [$tajuk[$g][0], $tajuk[$g][1], \App\Support\Bell::groupName($g), $x])->values();
    $masuk->isNotEmpty() && $bagi->push(['turun', 'ka', __('Came in over the last 24 hours'), $masuk]);
@endphp
<div data-loceng-isi data-tanda="{{ $b->marks() }}">
@if ($rows->isEmpty())
<p class="kosong"><x-ico n="ok" s="30" />{{ __('All clear. Nothing needs your attention.') }}</p>
@endif
@foreach ($bagi as [$i, $w, $t, $x])<section><h3><i class="{{ $w }}"><x-ico :n="$i" s="18" /></i>{{ $t }}</h3><ul>
    @foreach ($x as $r)@php($k = $r['past'] ? implode(', ', array_filter([$r['text'], $r['at']->copy()->locale(app()->getLocale())->diffForHumans()])) : $r['text'])<li><a @class(['lc-r', 'baru' => $r['new']]) href="{{ $r['url'] }}">@if ($r['mark'])<x-tanda :c="$r['mark']" s="34" />@endif<span><strong>{{ $r['label'] }}@if ($r['new'])<em>{{ __('Unread') }}</em>@endif</strong>@if ($k)<small>{{ $k }}</small>@endif</span><b class="{{ $r['past'] ? 'lc-m' : 'lc-'.$r['tone'] }}">{{ $r['count'] }}</b><x-ico n="kanan" s="16" /></a></li>
    @endforeach
</ul></section>
@endforeach
</div>
