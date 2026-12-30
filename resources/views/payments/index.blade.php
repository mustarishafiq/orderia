<x-layout :title="__('Online payments')" at="payments">
@if ($l?->broken_at)<section class="kd perlu"><i><x-ico n="amaran" s="22" /></i><div><strong>{{ __('Buyers cannot pay online') }}</strong><p>{{ $l->failed }}</p></div>@can('admin')<a class="bt h" href="{{ route('gateway') }}"><x-ico n="sambung" />{{ __('Connect again') }}</a>@endcan</section>@endif
@if ($l || $list->isNotEmpty() || array_sum($n))
<div class="by-j">
    <section class="kd"><i class="ka"><x-ico n="duit" s="22" /></i><div><span>{{ __('Received today') }}</span><strong>{{ rm($jum[0]) }}</strong></div></section>
    <section class="kd"><i class="kc"><x-ico n="kalendar" s="22" /></i><div><span>{{ __('Last 30 days') }}</span><strong>{{ rm($jum[1]) }}</strong></div></section>
    @if ($cuba)<p class="nota-kos"><x-ico n="amaran" s="18" /><span>{{ __('These are test payments. No money came in.') }}</span></p>@endif
</div>
<section class="kd jadual-kd">
    <nav class="tabs" aria-label="{{ __('Online payments') }}">@foreach (['paid' => __('Paid'), 'open' => __('Waiting'), 'stuck' => __('Needs a look')] as $k => $t)<a @class(['merah' => $k === 'stuck' && $n['stuck']]) href="{{ route('payments', ['tab' => $k]) }}" @if ($tab === $k) aria-current="page" @endif>{{ $t }}@if ($n[$k] ?? 0)<em>{{ number_format($n[$k]) }}</em>@endif</a>@endforeach</nav>
    <form class="cari-baris" role="search"><input type="hidden" name="tab" value="{{ $tab }}"><label class="cari"><x-ico n="cari" /><span class="sr">{{ __('Search payments') }}</span><input type="search" name="search" value="{{ $search }}" placeholder="{{ __('Order number, name or payment reference') }}"></label>
        <a class="bt rk" href="{{ route('payments.csv') }}"><x-ico n="turun" /><span>{{ __('Download') }}</span></a>@can('admin')<a class="bt rk" href="{{ route('gateway') }}"><x-ico n="tetapan" /><span>{{ __('Settings') }}</span></a>@endcan</form>
    @forelse ($list as $p)
    <div @class(['by-b', 'teruk' => $p->isStuck()])>
        <i @class(['by-i', 'm-'.($p->method ?? 'other')])><x-ico :n="$p->status === 'open' ? 'jam' : \App\Models\Payment::METHOD_ICONS[$p->method ?? 'other']" s="21" /></i>
        <div class="by-o"><strong><span>{{ $p->order->name }}</span><a class="ln" href="{{ route('orders.show', $p->order_id) }}">#{{ $p->order->number }}</a></strong><span class="kelabu">{{ $p->isStuck() ? $p->trouble()[0].'. '.$p->trouble()[1] : ($p->status === 'open' ? __('The buyer opened the payment page') : $p->methodName()) }}</span></div>
        <div class="hujung"><strong>{{ rm($p->amount) }}</strong><small class="kelabu">{{ bila($p->paid_at ?? $p->created_at) }}</small></div>
        @if ($p->isStuck())<button type="button" class="bt" data-buka="p-selesai{{ $p->id }}"><x-ico n="ok" />{{ __('Mark as settled') }}</button>@endif
    </div>
    @empty<div class="kosong besar"><x-ico :n="$search !== '' ? 'cari' : 'kad'" s="40" /><strong>{{ $search !== '' ? __('No payments match.') : ['paid' => __('No online payments yet.'), 'open' => __('Nobody is paying right now.'), 'stuck' => __('No payment needs a look.')][$tab] }}</strong>@if ($search === '')<p>{{ ['paid' => __('Payments show up here as soon as buyers pay.'), 'open' => __('Buyers who opened the payment page show up here until they pay.'), 'stuck' => __('Payments that come in late or twice show up here.')][$tab] }}</p>@endif</div>@endforelse
    {{ $list->links('pager') }}
</section>
@foreach ($list as $p)@if ($p->isStuck())<x-bayaran-panel :p="$p" />@endif @endforeach
@else
<section class="kd kosong besar"><x-ico n="kad" s="40" /><strong>{{ __('Let buyers pay online') }}</strong><p>{{ __('Orders are confirmed by themselves once the money is in. No more checking receipts.') }}</p>@can('admin')<a class="bt h" href="{{ route('gateway') }}"><x-ico n="sambung" />{{ __('Set it up') }}</a>@endcan</section>
@endif
</x-layout>
