@php($tabs = ['waiting' => __('Waiting for parcel'), 'refund' => __('To refund'), 'done' => __('Finished'), 'cancelled' => __('Cancelled'), 'all' => __('All')])
<x-layout :title="__('Returns')" at="returns">
<section class="kd senarai">
    <nav class="tabs" aria-label="{{ __('Return status') }}">@foreach ($tabs as $k => $t)<a href="{{ route('returns', ['tab' => $k]) }}" @if ($tab === $k) aria-current="page" @endif>{{ $t }}<em>{{ number_format($n[$k]) }}</em></a>@endforeach</nav>
    <form class="cari-baris" role="search"><input type="hidden" name="tab" value="{{ $tab }}">
        <label class="cari"><x-ico n="cari" /><span class="sr">{{ __('Search returns') }}</span><input type="search" name="search" value="{{ $search }}" placeholder="{{ __('Order number, name, phone or tracking') }}"></label>
        <button type="button" class="bt h rk" data-buka="p-pulang"><x-ico n="pulang" /><span>{{ __('New return') }}</span></button></form>
    @if ($returns->isNotEmpty())<div class="kepala" aria-hidden="true"><span>{{ __('Products') }}</span><span>{{ __('Refund') }}</span><span>{{ __('Customer') }}</span><span>{{ __('Reason') }}</span><span>{{ __('Status') }}</span><span></span></div>@endif
    @forelse ($returns as $r)
    <article class="od">
        <div class="oh"><i class="ikon-r r-{{ $r->reason }}"><x-ico :n="$r::REASONS[$r->reason]" s="17" /></i><a class="ln" href="{{ route('returns.show', $r) }}">#{{ $r->order->number }}</a><span>{{ $r->order->channelInfo()['name'] }}</span><time class="kelabu" datetime="{{ $r->created_at->toIso8601String() }}">{{ bila($r->created_at) }}</time></div>
        <div class="ob">
            <div class="c0">@foreach ($r->items->take(3) as $i)<div class="it"><x-pic :p="$i->item->product" :name="$i->item->name" /><div><strong>{{ $i->item->name }}</strong><span class="kelabu">{{ $i->item->variant ?: $i->item->sku }}</span></div><b>x {{ $i->qty }}</b></div>@endforeach
                @if ($r->items->count() > 3)<span class="kelabu">{{ __('and :n more products', ['n' => $r->items->count() - 3]) }}</span>@endif</div>
            <div class="c1"><strong>{{ $r->refund ? rm($r->refund) : __('No refund') }}</strong>@if ($r->refund && in_array($r->status, ['refund', 'done']))<span class="st b-{{ $r->refunded_at ? 'ok' : 'low' }}">{{ $r->refunded_at ? __('Refunded') : __('Not refunded yet') }}</span>@endif</div>
            <div class="c2"><span>{{ $r->order->name }}</span><span class="kelabu">{{ $r->order->place() }}</span></div>
            <div class="c3"><span>{{ $r->reasonName() }}</span><span class="kelabu">{{ $r->parcel ? ($r->tracking ?: __($r->order->courierInfo()['name'])) : __('Refund only') }}</span></div>
            <div class="c4"><span class="st r-{{ $r->status }}">{{ $r->statusName() }}</span></div>
            <div class="c5"><a class="bt {{ in_array($r->status, ['waiting', 'refund']) ? 'l' : '' }}" href="{{ route('returns.show', $r) }}">@if ($r->status === 'waiting' && Gate::check('stock'))<x-ico n="kotak" /><span>{{ __('Check in') }}</span>@elseif ($r->status === 'refund' && Gate::check('sales'))<x-ico n="duit" /><span>{{ __('Refund money') }}</span>@else<x-ico n="mata" /><span>{{ __('View') }}</span>@endif</a></div>
        </div>
    </article>
    @empty
    <div class="kosong besar"><x-ico :n="$search ? 'cari' : 'pulang'" s="40" /><strong>{{ $search ? __('No returns match.') : __('No returns here.') }}</strong>@unless ($search)<p>{{ __('When a parcel comes back, scan its label or type the order number.') }}</p>@endunless</div>
    @endforelse
    {{ $returns->links('pager') }}
</section>
<x-panel id="p-pulang" :title="__('New return')"><form action="{{ route('returns.find') }}">
    <p>{{ __('Scan the label on the parcel, or type its order number or tracking.') }}</p>
    <label class="md">{{ __('Order number or tracking') }}<input name="order" required maxlength="60" autocomplete="off" autofocus value="{{ old('order') }}"></label>
    <div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="silang" />{{ __('Close') }}</button><button class="bt h"><x-ico n="cari" />{{ __('Find order') }}</button></div></form></x-panel>
</x-layout>
