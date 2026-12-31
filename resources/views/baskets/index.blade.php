<x-layout :title="__('Unfinished carts')" at="baskets">
@if ($s['sum'] || $s['n'])
<section class="kd bs-a"><div><i class="kb"><x-ico n="jam" s="22" /></i><span><small>{{ __('Waiting in carts') }}</small><b>{{ rm($s['sum']) }}</b></span></div>
    <div><i class="kg"><x-ico n="ok" s="22" /></i><span><small>{{ __('From reminders, last 30 days') }}</small><b>{{ rm($s['won']) }}</b> <em>{{ trans_choice('1 order|:n orders', $s['n'], ['n' => number_format($s['n'])]) }}</em></span></div></section>
@endif
<section class="kd jadual-kd bs">
    <nav class="tabs" aria-label="{{ __('Unfinished carts') }}">@foreach ($tabs as $k => [$n, $c])<a href="{{ route('baskets', ['tab' => $k]) }}" @if ($tab === $k) aria-current="page" @endif>{{ $n }} <em>{{ number_format($c) }}</em></a>@endforeach</nav>
    @if ($tab !== 'won' && ($tabs[$tab][1] > 5 || $q !== ''))<form class="cari-baris" role="search"><input type="hidden" name="tab" value="{{ $tab }}"><label class="cari"><x-ico n="cari" /><span class="sr">{{ __('Search carts') }}</span><input type="search" name="search" value="{{ $q }}" placeholder="{{ __('Name or phone number') }}"></label></form>@endif
    @forelse ($rows as $b)
    @php($isi = collect($b->items)->filter(fn ($n, $id) => isset($barang[$id])))
    <article class="bs-r">
        <div class="bs-n">@if ($tab === 'won')<strong>{{ $b->order->name }}</strong><a class="ln" href="{{ route('orders.show', $b->order) }}">#{{ $b->order->number }}</a>@else<strong>{{ $b->name ?: __('No name yet') }}</strong><span class="kelabu">{{ nomborTelefon($b->phone) }}</span>@endif</div>
        <div class="bs-g"><span class="bs-p">@foreach ($isi->take(3) as $id => $n)<x-pic :p="$barang[$id]" s="42" />@endforeach</span>
            <span class="kelabu">{{ $isi->take(2)->map(fn ($n, $id) => $n.' x '.$barang[$id]->name)->implode(', ') }}@if ($isi->count() > 2) {{ __('and :n more', ['n' => $isi->count() - 2]) }}@endif</span></div>
        <div class="bs-t"><b>{{ rm($tab === 'won' ? $b->order->total : $b->total) }}</b><span class="kelabu">@if ($tab === 'won'){{ __('Ordered :t', ['t' => bila($b->order->created_at)]) }}@elseif ($tab === 'sent'){{ __('Reminded :t', ['t' => bila($b->reminded_at)]) }}@if ($b->user)<br>{{ $b->user->name }}@endif @else{{ __('Left :t', ['t' => bila($b->seen_at)]) }}@endif</span></div>
        @if ($tab !== 'won')<div class="bs-k"><form method="post" action="{{ route('baskets.remind', $b) }}" target="_blank" data-luar>@csrf<button @class(['bt', 'h' => $tab === 'wait'])><x-ico n="wa" />{{ $tab === 'wait' ? __('Remind') : __('Remind again') }}</button></form>
            <form method="post" action="{{ route('baskets.destroy', $b) }}">@csrf @method('delete')<button class="bt" title="{{ __('Remove') }}"><x-ico n="silang" /><span class="sr">{{ __('Remove :n', ['n' => $b->name ?: nomborTelefon($b->phone)]) }}</span></button></form></div>@endif
    </article>
    @empty<div class="kosong besar"><x-ico :n="$q !== '' ? 'cari' : 'beg'" s="40" /><strong>{{ $q !== '' ? __('No carts match.') : ['wait' => __('No carts to remind about.'), 'sent' => __('Nobody has been reminded yet.'), 'won' => __('No orders after a reminder yet.')][$tab] }}</strong>@if ($q === '' && $tab === 'wait')<p>{{ $f->baskets ? __('A cart appears here one hour after a buyer types a phone number and leaves.') : __('Cart reminders are turned off in Online shop.') }}</p>@endif</div>@endforelse
    {{ $rows->links('pager') }}
</section>
<p class="kelabu bs-w">{{ __('WhatsApp opens with the message ready, and you press send. Carts are deleted after :n days.', ['n' => \App\Support\BasketDesk::KEEP]) }}</p>
</x-layout>
