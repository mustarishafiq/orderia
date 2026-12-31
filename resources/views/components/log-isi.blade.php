{{-- Isi satu baris log: nama perkara dan apa yang berubah. --}}
@props(['x', 'src', 'nota' => true])
@php
    use App\Support\Trail;
    $on = $src === 'stock' ? $x->product : null;
@endphp
@if ($src === 'order')
<span class="ak-s"><a class="ln" href="{{ route('orders.show', $x->order_id) }}">#{{ $x->order->number }}</a> {{ $x->order->name }}@if ($x->note)<small>{{ $x->note }}</small>@endif</span>
@elseif ($src === 'stock')
<span class="ak-s ak-q"><x-pic :p="$on" s="36" /><span class="ak-x"><a class="ln" href="{{ $on->bundle ? route('products', ['search' => $on->name]) : route('stock.show', $on) }}">{{ trim($on->name.' '.$on->variant) }}</a><span><b class="{{ $x->qty < 0 ? 'ak-t' : 'ak-n' }}">{{ $x->qty > 0 ? '+' : '' }}{{ number_format($x->qty) }}</b> <span class="kelabu">{{ __('now :n', ['n' => number_format($x->balance)]) }}</span></span>@if ($nota && $x->note)<small>{{ $x->note }}</small>@endif</span></span>
@else
@php($nama = Trail::label($x))
@php($url = Trail::url($x))
@php($beza = Trail::lines($x))
@if ($nama)<span class="ak-s">@if ($url)<a class="ln" href="{{ $url }}">{{ $nama }}</a>@else{{ $nama }}@endif @if ($x->ip)<span class="kelabu">{{ $x->ip }}</span>@endif</span>@endif
@if ($beza)<dl class="ak-b">@foreach (array_filter($beza, fn ($b) => $b['new'] !== null) as $b)<div><dt>{{ $b['label'] }}</dt><dd>@if ($b['old'] !== null)<del><span class="sr">{{ __('Before:') }}</span> {{ $b['old'] }}</del>@endif <ins><span class="sr">{{ __('Now:') }}</span> {{ $b['new'] }}</ins></dd></div>@endforeach
@if ($lain = array_column(array_filter($beza, fn ($b) => $b['new'] === null), 'label'))<div><dt>{{ __('Also changed') }}</dt><dd>{{ implode(', ', array_unique($lain)) }}</dd></div>@endif</dl>@endif
@endif
