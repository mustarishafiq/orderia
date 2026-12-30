<x-layout :title="__('Customers')" at="customers">
<section class="kd jadual-kd">
    @if ($lama)@include('customers.tab', ['tab' => 'customers'])@endif
    <form class="cari-baris" role="search"><label class="cari"><x-ico n="cari" /><span class="sr">{{ __('Search customers') }}</span><input type="search" name="search" value="{{ $search }}" placeholder="{{ __('Name, phone or city') }}"></label>@can('admin')<a class="bt rk" href="{{ route('import', ['kind' => 'customers']) }}"><x-ico n="naik" /><span>{{ __('Import') }}</span></a>@endcan</form>
    @if ($customers->isNotEmpty())<div class="tb tc th" aria-hidden="true"><span>{{ __('Customer') }}</span><span>{{ __('City') }}</span><span>{{ __('Orders') }}</span><span>{{ __('Total spent') }}</span><span>{{ __('Last order') }}</span><span></span></div>@endif
    @forelse ($customers as $c)
    <div class="tb tc"><div class="nm"><x-muka :u="$c" s="44" /><div><a class="ln" href="{{ route('customers.show', $c) }}">{{ $c->name }}</a><span class="kelabu">{{ nomborTelefon($c->phone) }}</span></div></div><span class="bd">{{ $c->city ?: '-' }}</span><span class="no">{{ trans_choice(':n order|:n orders', $c->n + $c->past_n, ['n' => number_format($c->n + $c->past_n)]) }}</span><strong class="hg">{{ rm((int) $c->spent + $c->past_rm) }}</strong><span class="ol kelabu">{{ ($d = max((string) $c->last, (string) $c->getRawOriginal('past_at'))) ? tarikh(\Illuminate\Support\Carbon::parse($d)) : '-' }}</span><span class="ak"><a class="bt l" href="{{ route('orders.create', ['customer' => $c->id]) }}"><x-ico n="tambah" /><span>{{ __('Order') }}</span></a></span></div>
    @empty<div class="kosong besar"><x-ico n="orang" s="40" /><strong>{{ $search ? __('No customers match.') : __('No customers yet.') }}</strong>@unless ($search)<p>{{ __('Customers are saved by themselves when you create an order.') }}</p>@endunless</div>@endforelse
    {{ $customers->links('pager') }}
</section>
</x-layout>
