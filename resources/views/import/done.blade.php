@php($order = $i->kind === 'orders') @php($jadi = $i->added + $i->changed)
<x-layout :title="$order ? __('Import orders') : __('Import products')" :at="$i->kind" :back="route('import', ['kind' => $i->kind])">
<section class="kd siap{{ $jadi ? '' : ' henti' }}"><i><x-ico :n="$jadi ? 'ok' : 'amaran'" s="26" w="2.6" /></i><div><h2>{{ $order ? trans_choice(':n order saved|:n orders saved', $i->added, ['n' => number_format($i->added)]) : trans_choice(':n product saved|:n products saved', $jadi, ['n' => number_format($jadi)]) }}</h2><p class="kelabu potong">{{ $i->name }}, {{ bila($i->done_at) }}{{ $i->user ? ', '.$i->user->name : '' }}</p></div>
    <div class="siap-b"><a class="bt h" href="{{ $order ? route('orders', ['tab' => 'new']) : route('products') }}"><x-ico :n="$order ? 'order' : 'kotak'" />{{ $order ? __('View orders') : __('View products') }}</a><a class="bt" href="{{ route('import', ['kind' => $i->kind]) }}"><x-ico n="naik" />{{ __('Another file') }}</a></div></section>
<dl class="jubin j{{ $order ? 3 : 4 }}"><div class="jb-a"><dt><x-ico n="tambah" s="18" />{{ $order ? __('New orders') : __('New products') }}</dt><dd>{{ number_format($i->added) }}</dd></div>@unless ($order)<div class="jb-c"><dt><x-ico n="ubah" s="18" />{{ __('Updated') }}</dt><dd>{{ number_format($i->changed) }}</dd></div>@endunless<div class="jb-f"><dt><x-ico n="ok" s="18" />{{ $order ? __('Skipped') : __('No change') }}</dt><dd>{{ number_format($i->skipped) }}</dd></div><div class="jb-e"><dt><x-ico n="amaran" s="18" />{{ __('Rows with problems') }}</dt><dd>{{ number_format($i->bad) }}</dd></div></dl>
@if ($i->bad)
<section class="kd jadual-kd"><div class="kh"><h2>{{ __('Rows left out') }}</h2>@if ($sheet)<a class="bt" href="{{ route('import.problems', $i) }}"><x-ico n="turun" />{{ __('Download to fix') }}</a>@endif</div>
    @if ($sheet)
    <p class="petua-x">{{ __('Fix them in the downloaded file, then upload that file. Rows already saved are not in it.') }}</p>
    @foreach (array_slice($sheet['why'], 0, 25, true) as $n => $w)<div class="tb xb xb2"><span class="xb-n"><small>{{ __('Row') }}</small>{{ $n }}</span><div class="xb-t"><strong>{{ Str::limit(implode(', ', array_slice(array_filter($sheet['rows'][$n] ?? [], fn ($v) => $v !== ''), 0, 3)), 90) }}</strong><ul class="xb-s"><li>{{ Str::limit($w, 300) }}</li></ul></div></div>@endforeach
    @if (count($sheet['why']) > 25)<p class="lagi kelabu">{{ __('and :n more', ['n' => number_format(count($sheet['why']) - 25)]) }}</p>@endif
    @else<p class="petua-x">{{ __('The details are deleted after a week to protect your customers.') }}</p>@endif
</section>
@endif
</x-layout>
