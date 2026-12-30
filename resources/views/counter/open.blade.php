@php($tutup = $places->reject(fn ($w) => isset($open[$w->id]))->values())
<x-layout :title="__('Counter')" at="counter">
<div class="gm kn-o">
    <div class="gl">
        @if ($open->isNotEmpty())
        <section class="kd"><h2>{{ __('Open counters') }}</h2>
            <div class="st-b">@foreach ($open as $s)<a href="{{ route('counter', ['shift' => $s->id]) }}"><i class="ikon-g w-hi"><x-ico n="kaunter" s="21" /></i><span><strong>{{ $s->warehouse->name }}</strong><small>{{ $s->user?->name }}, {{ bila($s->created_at) }}</small></span><span class="st b-ok">{{ __('Open') }}</span><x-ico n="kanan" s="16" /></a>@endforeach</div></section>
        @endif
        <section class="kd jadual-kd"><div class="kh"><h2>{{ __('Past shifts') }}</h2>@if ($last->isNotEmpty())<a class="ln" href="{{ route('counter.shifts') }}">{{ __('View all') }}</a>@endif</div>
            @forelse ($last as $s)@include('counter.baris', ['many' => $places->count() > 1])@empty<div class="kosong"><x-ico n="kaunter" s="36" /><strong>{{ __('No shifts yet.') }}</strong><p>{{ __('Each shift keeps its sales, its cash and what was counted at the end.') }}</p></div>@endforelse</section>
    </div>
    @if ($tutup->isNotEmpty())
    <form method="post" action="{{ route('counter') }}" class="kd ringkas">@csrf
        <div class="kn-m"><i><x-ico n="kaunter" s="28" /></i><h2>{{ __('Open the counter') }}</h2><p class="kelabu">{{ __('Count the small change in the till before the first sale.') }}</p></div>
        @if ($places->count() > 1)<div class="pilihan pil-g">@foreach ($tutup as $w)<label><input type="radio" name="warehouse" value="{{ $w->id }}" required @checked((int) old('warehouse', $tutup->count() === 1 ? $w->id : 0) === $w->id)><span><strong>{{ $w->name }}</strong><small>{{ $w->place() ?: __('Stock leaves from here') }}</small></span></label>@endforeach</div>@else<input type="hidden" name="warehouse" value="{{ $tutup[0]->id }}">@endif
        <label class="md">{{ __('Cash in the till now (RM)') }}<input name="opening" class="kn-w" required inputmode="decimal" pattern="[0-9]+(\.[0-9]{1,2})?" autocomplete="off" placeholder="0.00" value="{{ old('opening') }}"></label>
        <button class="bt h besar"><x-ico n="main" />{{ __('Start selling') }}</button>
    </form>
    @endif
</div>
</x-layout>
