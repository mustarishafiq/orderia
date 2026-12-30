<x-layout :title="__('Purchases')" at="purchases">
<section class="kd jadual-kd">
    @include('purchases.tabs')
    <form class="cari-baris" role="search"><input type="hidden" name="tab" value="{{ $tab }}">
        <label class="cari"><x-ico n="cari" /><span class="sr">{{ __('Search purchases') }}</span><input type="search" name="search" value="{{ $search }}" placeholder="{{ __('PO number, supplier or product') }}"></label>
        @if ($admin)<a class="bt h rk" href="{{ route('purchases.create') }}"><x-ico n="tambah" /><span>{{ __('New purchase') }}</span></a>@endif</form>
    @if ($list->isNotEmpty())<div @class(['tb', 'tb-b', 'th', 'tiada-h' => ! $admin]) aria-hidden="true"><span>{{ __('Purchase') }}</span><span>{{ __('Products') }}</span><span>{{ __('Arrived') }}</span><span>{{ __('Expected') }}</span>@if ($admin)<span>{{ __('Total') }}</span>@endif<span>{{ __('Status') }}</span><span></span></div>@endif
    @forelse ($list as $p)
    @php([$n, $w] = $p->stage())
    @php($qty = $p->items->sum('qty'))
    @php($got = $p->items->sum('got'))
    <div @class(['tb', 'tb-b', 'tiada-h' => ! $admin])>
        <div class="b1"><a class="ln" href="{{ route('purchases.show', $p) }}">{{ $p->code() }}</a><span class="kelabu">{{ $p->supplier?->name ?? __('No supplier yet') }}</span></div>
        <div class="b2"><div class="tindih">@foreach ($p->items->take(3) as $i)<x-pic :p="$i->product" s="38" />@endforeach</div><span>{{ trans_choice(':n product|:n products', $p->items->count(), ['n' => $p->items->count()]) }}<small class="kelabu">{{ trans_choice(':n unit|:n units', (int) $qty, ['n' => number_format($qty)]) }}</small></span></div>
        <div class="b3"><span>{{ __(':a of :b', ['a' => number_format($got), 'b' => number_format($qty)]) }}</span><div class="bar"><i class="b-ok" style="width: {{ $qty ? round($got / $qty * 100) : 0 }}%"></i></div></div>
        <div class="b4"><small>{{ __('Expected') }}</small><span @class(['turun' => $p->isLate()])>{{ $p->expect_on ? tarikh($p->expect_on) : '-' }}</span></div>
        @if ($admin)<div class="b5"><strong>{{ rm($p->total) }}</strong>@unless (in_array($p->status, ['draft', 'cancelled']))<small @class(['naik' => $p->paid_at, 'kelabu' => ! $p->paid_at])>{{ $p->paid_at ? __('Paid') : __('Not paid') }}</small>@endunless</div>@endif
        <div class="b6"><span class="st {{ $w }}">{{ $n }}</span></div>
        <div class="b7">@if ($p->isComing())<a class="bt l" href="{{ route('purchases.show', $p) }}#terima"><x-ico n="kotak" />{{ __('Receive') }}</a>@elseif ($p->status === 'draft' && $admin)<a class="bt l" href="{{ route('purchases.edit', $p) }}"><x-ico n="ubah" />{{ __('Edit') }}</a>@else<a class="bt" href="{{ route('purchases.show', $p) }}"><x-ico n="mata" />{{ __('View') }}</a>@endif</div>
    </div>
    @empty
    <div class="kosong besar"><x-ico :n="$search ? 'cari' : 'troli'" s="40" /><strong>{{ $search ? __('No purchases match.') : __('No purchases here.') }}</strong>@if (! $search && $admin)<a class="bt h" href="{{ route('purchases.create') }}"><x-ico n="tambah" />{{ __('New purchase') }}</a>@endif</div>
    @endforelse
    {{ $list->links('pager') }}
</section>
</x-layout>
