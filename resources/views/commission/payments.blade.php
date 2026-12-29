<x-layout :title="__('Commission')" at="commission">
<section class="kd jadual-kd">
    @include('commission.atas', ['tab' => 'payments'])
    @if ($payouts->isNotEmpty())<div class="tb th tb-p" aria-hidden="true"><span>{{ __('Seller') }}</span><span>{{ __('Orders') }}</span><span>{{ __('Commission') }}</span><span>{{ __('Bonus or deduction') }}</span><span>{{ __('Paid') }}</span><span></span></div>@endif
    @forelse ($payouts as $p)
    <div class="tb tb-p"><div class="nm"><x-muka :u="$p->seller->face()" s="38" /><div><strong>{{ $p->seller->name }}</strong><span class="kelabu">{{ tarikh($p->paid_on) }}@if ($p->ref), {{ $p->ref }}@endif</span></div></div><span class="bo">{{ number_format($p->orders) }}<small> {{ __('orders') }}</small></span><span class="jk">{{ rm($p->amount) }}</span><span class="cj">{{ $p->extra ? rm($p->extra) : '-' }}</span><strong class="tr">{{ rm($p->total()) }}</strong><a class="bt" href="{{ route('commission.payment', $p) }}"><x-ico n="mata" /><span>{{ __('View') }}</span></a></div>
    @empty<div class="kosong besar"><x-ico n="duit" s="40" /><strong>{{ __('No commission paid yet.') }}</strong><p>{{ __('Payments you record are kept here, with a slip for each seller.') }}</p></div>@endforelse
    {{ $payouts->links('pager') }}
</section>
</x-layout>
