@php
    $k = $i->kind; $jadi = $i->added + $i->changed; $n = fn ($x) => ['n' => number_format($x)];
    $buka = ['orders' => [route('orders', ['tab' => 'new']), __('View orders'), 'order'], 'products' => [route('products'), __('View products'), 'kotak'], 'customers' => [route('customers'), __('View customers'), 'orang'], 'past' => [route('past'), __('View old orders'), 'sejarah']][$k];
    $ubah = in_array($k, ['products', 'customers']);
@endphp
<x-layout :title="['orders' => __('Import orders'), 'products' => __('Import products'), 'customers' => __('Import customers'), 'past' => __('Import old orders')][$k]" :at="$k === 'past' ? 'customers' : $k" :back="route('import', ['kind' => $k])">
@if ($i->undone_at)
<section class="kd siap henti"><i><x-ico n="pulang" s="26" w="2.4" /></i><div><h2>{{ __('This import was undone') }}</h2><p class="kelabu potong">{{ $i->name }}, {{ bila($i->undone_at) }}</p></div>
    <div class="siap-b"><a class="bt h" href="{{ route('import', ['kind' => $k]) }}"><x-ico n="naik" />{{ __('Another file') }}</a></div></section>
@else
<section class="kd siap{{ $jadi ? '' : ' henti' }}"><i><x-ico :n="$jadi ? 'ok' : 'amaran'" s="26" w="2.6" /></i><div><h2>{{ match ($k) {
    'orders' => trans_choice(':n order saved|:n orders saved', $i->added, $n($i->added)),
    'products' => trans_choice(':n product saved|:n products saved', $jadi, $n($jadi)),
    'customers' => trans_choice(':n customer saved|:n customers saved', $jadi, $n($jadi)),
    'past' => trans_choice(':n old order saved|:n old orders saved', $i->added, $n($i->added)),
} }}</h2><p class="kelabu potong">{{ $i->name }}, {{ bila($i->done_at) }}{{ $i->user ? ', '.$i->user->name : '' }}</p></div>
    <div class="siap-b"><a class="bt h" href="{{ $buka[0] }}"><x-ico :n="$buka[2]" />{{ $buka[1] }}</a><a class="bt" href="{{ route('import', ['kind' => $k]) }}"><x-ico n="naik" />{{ __('Another file') }}</a></div></section>
<dl class="jubin j{{ $ubah ? 4 : 3 }}"><div class="jb-a"><dt><x-ico n="tambah" s="18" />{{ ['orders' => __('New orders'), 'products' => __('New products'), 'customers' => __('New customers'), 'past' => __('Old orders')][$k] }}</dt><dd>{{ number_format($i->added) }}</dd></div>@if ($ubah)<div class="jb-c"><dt><x-ico n="ubah" s="18" />{{ __('Updated') }}</dt><dd>{{ number_format($i->changed) }}</dd></div>@endif<div class="jb-f"><dt><x-ico n="ok" s="18" />{{ $ubah ? __('No change') : __('Skipped') }}</dt><dd>{{ number_format($i->skipped) }}</dd></div><div class="jb-e"><dt><x-ico n="amaran" s="18" />{{ __('Rows with problems') }}</dt><dd>{{ number_format($i->bad) }}</dd></div></dl>
@if ($i->bad)
<section class="kd jadual-kd"><div class="kh tertinggal"><h2>{{ __('Rows left out') }}</h2>@if ($sheet)<a class="bt" href="{{ route('import.problems', $i) }}"><x-ico n="turun" />{{ __('Download to fix') }}</a>@endif</div>
    @if ($sheet)
    <p class="petua-x">{{ __('Fix them in the downloaded file, then upload that file. Rows already saved are not in it.') }}</p>
    @foreach (array_slice($sheet['why'], 0, 25, true) as $r => $w)<div class="tb xb xb2"><span class="xb-n"><small>{{ __('Row') }}</small>{{ $r }}</span><div class="xb-t"><strong>{{ Str::limit(implode(', ', array_slice(array_filter($sheet['rows'][$r] ?? [], fn ($v) => $v !== ''), 0, 3)), 90) }}</strong><ul class="xb-s"><li>{{ Str::limit($w, 300) }}</li></ul></div></div>@endforeach
    @if (count($sheet['why']) > 25)<p class="lagi kelabu">{{ __('and :n more', ['n' => number_format(count($sheet['why']) - 25)]) }}</p>@endif
    @else<p class="petua-x">{{ __('The details are deleted after a week to protect your customers.') }}</p>@endif
</section>
@endif
@if ($i->canUndo() && Gate::check('admin'))
<section class="kd mv-u"><div><h2>{{ __('Wrong file?') }}</h2><p class="kelabu">{{ $k === 'past' ? __('Takes these old orders out again. New customers who have no other orders go too.') : __('Takes the new customers out again. Customers who have ordered or were edited stay.') }}</p></div><button type="button" class="bt x" data-buka="p-batal"><x-ico n="pulang" />{{ __('Undo this import') }}</button></section>
<x-panel id="p-batal" :title="__('Undo this import')"><form method="post" action="{{ route('import.undo', $i) }}">@csrf<p>{{ $k === 'past' ? trans_choice(':n old order from this file will be removed.|:n old orders from this file will be removed.', $i->added, $n($i->added)) : trans_choice('Up to :n customer from this file will be removed.|Up to :n customers from this file will be removed.', $i->added, $n($i->added)) }} {{ __('You can upload the file again later.') }}</p>@if ($i->changed)<p class="nota-kos"><x-ico n="amaran" s="18" /><span>{{ __('Details that were updated stay as they are now.') }}</span></p>@endif<div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="silang" />{{ __('Close') }}</button><button class="bt x"><x-ico n="pulang" />{{ __('Undo') }}</button></div></form></x-panel>
@endif
@endif
</x-layout>
