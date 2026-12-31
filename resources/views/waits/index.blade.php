<x-layout :title="__('Waiting for stock')" at="waits">
<section class="kd jadual-kd bs ws">
    <nav class="tabs" aria-label="{{ __('Waiting for stock') }}">@foreach ($tabs as $k => [$n, $c])<a href="{{ route('waits', ['tab' => $k]) }}" @if ($tab === $k) aria-current="page" @endif>{{ $n }} <em>{{ number_format($c) }}</em></a>@endforeach</nav>
    @if ($tab !== 'won' && ($rows->total() > 5 || $q !== ''))<form class="cari-baris" role="search"><input type="hidden" name="tab" value="{{ $tab }}"><label class="cari"><x-ico n="cari" /><span class="sr">{{ __('Search') }}</span><input type="search" name="search" value="{{ $q }}" placeholder="{{ $tab === 'short' ? __('Product') : __('Product, name or phone') }}"></label></form>@endif
    @if ($tab === 'short')
    @foreach ($rows as $x)<a class="ws-p" href="{{ route('stock.show', $x->product) }}"><x-pic :p="$x->product" s="46" /><span><strong>{{ $x->product->name }}</strong><small>{{ $x->product->variant }}</small></span><span class="ws-n"><b>{{ trans_choice('1 buyer|:n buyers', $x->n, ['n' => number_format($x->n)]) }}</b><small>{{ __('Since :d', ['d' => tarikh(\Illuminate\Support\Carbon::parse($x->first))]) }}</small></span><x-ico n="kanan" s="18" /></a>@endforeach
    @else
    @foreach ($rows as $w)
    @if ($tab === 'ready' && ($loop->first || $rows[$loop->index - 1]->product_id !== $w->product_id))<header class="ws-h"><x-pic :p="$w->product" s="46" /><div><h2>{{ $w->product->name }}</h2><span class="kelabu">{{ $w->product->variant }}</span></div><div class="ws-n"><b>{{ __(':n in stock', ['n' => number_format($w->product->free())]) }}</b><small>{{ trans_choice('1 waiting|:n waiting', $many[$w->product_id], ['n' => number_format($many[$w->product_id])]) }}</small></div></header>@endif
    <article class="ws-r">
        <div>@if ($tab === 'won')<strong>{{ $w->order->name }}</strong><a class="ln" href="{{ route('orders.show', $w->order) }}">#{{ $w->order->number }}</a>@else<strong>{{ $w->name ?: nomborTelefon($w->phone) }}</strong>@if ($w->name)<span class="kelabu">{{ nomborTelefon($w->phone) }}</span>@endif @endif</div>
        @if ($tab !== 'ready')<div class="ws-g"><x-pic :p="$w->product" s="38" /><span>{{ $w->product->name }}<small>{{ $w->product->variant }}</small></span></div>@endif
        <div class="ws-t">@if ($tab === 'won')<b>{{ rm($w->order->total) }}</b><span class="kelabu">{{ bila($w->order->created_at) }}</span>@elseif ($tab === 'told')<span class="kelabu">{{ __('Told :t', ['t' => bila($w->told_at)]) }}</span>@if ($w->user)<span class="kelabu">{{ $w->user->name }}</span>@endif @else<span class="kelabu">{{ __('Asked :d', ['d' => tarikh($w->asked_at)]) }}</span>@endif</div>
        @if ($tab !== 'won')<div class="bs-k"><form method="post" action="{{ route('waits.tell', $w) }}" target="_blank" data-luar>@csrf<button @class(['bt', 'h' => $tab === 'ready'])><x-ico n="wa" />{{ $tab === 'ready' ? __('Tell') : __('Tell again') }}</button></form>
            <form method="post" action="{{ route('waits.destroy', $w) }}">@csrf @method('delete')<button class="bt" title="{{ __('Remove') }}"><x-ico n="silang" /><span class="sr">{{ __('Remove :n', ['n' => $w->name ?: nomborTelefon($w->phone)]) }}</span></button></form></div>@endif
    </article>
    @endforeach
    @endif
    @if ($rows->isEmpty())<div class="kosong besar"><x-ico :n="$q !== '' ? 'cari' : 'loceng'" s="40" /><strong>{{ $q !== '' ? __('Nothing matches.') : ['ready' => __('Nobody to tell right now.'), 'short' => __('Nobody is waiting for stock.'), 'told' => __('Nobody has been told yet.'), 'won' => __('No orders after a message yet.')][$tab] }}</strong>@if ($q === '' && $tab === 'ready')<p>{{ $f->waits ? __('When stock arrives for a product that buyers asked about, they are listed here.') : __('Back in stock requests are turned off in Online shop.') }}</p>@endif</div>@endif
    {{ $rows->links('pager') }}
</section>
@if (in_array($tab, ['ready', 'short'], true))<p class="kelabu bs-w">{{ $tab === 'short' ? __('Products most buyers are waiting for come first. Numbers are deleted after :n days.', ['n' => \App\Support\WaitDesk::KEEP]) : __('WhatsApp opens with the message ready, and you press send. Those who waited longest come first.') }}</p>@endif
</x-layout>
