<x-layout :title="__('Old orders')" at="customers" :back="$c ? route('customers.show', $c) : null">
<section class="kd jadual-kd">
    @if (! $c)@include('customers.tab', ['tab' => 'past'])@endif
    <form class="cari-baris" role="search">@if ($c)<input type="hidden" name="customer" value="{{ $c->id }}">@endif
        <label class="cari"><x-ico n="cari" /><span class="sr">{{ __('Search old orders') }}</span><input type="search" name="search" value="{{ $search }}" placeholder="{{ __('Search old orders') }}"></label>
        @if (count($years) > 1)<select name="year" class="ol-t" data-hantar aria-label="{{ __('Year') }}"><option value="">{{ __('Year') }}</option>@foreach ($years as $y)<option value="{{ $y }}" @selected($y === $year)>{{ $y }}</option>@endforeach</select>@endif</form>
    @if ($orders->isNotEmpty())<p class="ol-s"><span>@if ($c){{ $c->name }}, @endif{{ trans_choice(':n completed order|:n completed orders', $sum->n, ['n' => number_format($sum->n)]) }}</span><strong>{{ rm((int) $sum->rm) }}</strong></p>@endif
    @forelse ($orders as $o)<x-lama :o="$o" :who="! $c" />
    @empty<div class="kosong besar"><x-ico :n="$search || $year ? 'cari' : 'sejarah'" s="40" /><strong>{{ $search || $year ? __('No orders match.') : __('No old orders yet.') }}</strong>@if ($search || $year)<p>{{ __('Try another word or reset the filter.') }}</p>@else<p>{{ __('Orders from the system you used before are listed here.') }}</p>@can('admin')<a class="bt h" href="{{ route('import', ['kind' => 'past']) }}"><x-ico n="naik" />{{ __('Import old orders') }}</a>@endcan @endif</div>@endforelse
    {{ $orders->links('pager') }}
</section>
</x-layout>
