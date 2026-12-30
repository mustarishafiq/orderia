<x-layout :title="__('Counter shifts')" at="counter" :back="route('counter')">
<section class="kd jadual-kd">
    @if ($shifts->isNotEmpty())<div class="tb tb-sy th" aria-hidden="true"><span>{{ __('Shift') }}</span><span>{{ __('Sales count') }}</span><span>{{ __('Sales') }}</span><span>{{ __('Till') }}</span></div>@endif
    @forelse ($shifts as $s)@include('counter.baris')@empty<div class="kosong besar"><x-ico n="kaunter" s="40" /><strong>{{ __('No shifts yet.') }}</strong><p>{{ __('Each shift keeps its sales, its cash and what was counted at the end.') }}</p><a class="bt h" href="{{ route('counter') }}"><x-ico n="main" />{{ __('Open the counter') }}</a></div>@endforelse
    {{ $shifts->links('pager') }}
</section>
</x-layout>
