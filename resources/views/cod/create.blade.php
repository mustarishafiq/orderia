<x-layout :title="__('Record COD payment')" at="cod" :back="route('cod', ['courier' => $p['courier']])">
<div class="gm">
    <div class="gl">
        @if ($p['miss'])
        <section class="kd"><div class="kh"><h2>{{ __(':n numbers left out', ['n' => number_format(count($p['miss']))]) }}</h2><span class="kelabu">{{ __('Ask the courier about these') }}</span></div>
            <ul class="tinggal">@foreach ($p['miss'] as [$w, $why])<li><strong>{{ $w }}</strong><span class="st s-low">{{ $why }}</span></li>@endforeach</ul></section>
        @endif
        <section class="kd jadual-kd"><div class="kh"><h2>{{ trans_choice(':n order in this payment|:n orders in this payment', (int) $n, ['n' => number_format($n)]) }}</h2>@if ($moving)<span class="kelabu">{{ __(':n still on the way will be marked as delivered', ['n' => number_format($moving)]) }}</span>@endif</div>
            @forelse ($orders as $o)
            <div class="tb tb-r"><span class="od2"><a class="ln" href="{{ route('orders.show', $o) }}">#{{ $o->number }}</a><span>{{ $o->name }}</span></span><span class="tk2 kelabu">{{ $o->tracking ?: __('No tracking yet') }}</span><strong class="tr">{{ rm($o->total) }}</strong></div>
            @empty<div class="kosong besar"><x-ico n="cari" s="40" /><strong>{{ __('None of these orders are waiting for COD money.') }}</strong><a class="bt" href="{{ route('cod') }}"><x-ico n="kiri" />{{ __('Back to the list') }}</a></div>@endforelse
            @if ($n > $orders->count())<p class="lagi kelabu">{{ __('and :n more orders', ['n' => number_format($n - $orders->count())]) }}</p>@endif
        </section>
    </div>
    @if ($n)
    <form class="kd ringkas borang2" method="post" data-cod="{{ $sum }}">@csrf<input type="hidden" name="expected" value="{{ $sum }}">
        <div class="nk"><x-tanda :c="$c" s="38" /><div><strong>{{ __($c['name']) }}</strong><span class="kelabu">{{ trans_choice(':n order|:n orders', (int) $n, ['n' => number_format($n)]) }}</span></div></div>
        <div class="du"><span>{{ __('COD total') }}</span><strong>{{ rm($sum) }}</strong></div>
        <label class="md">{{ __('Money received (RM)') }}<input name="received" required inputmode="decimal" pattern="[0-9]+(\.[0-9]{1,2})?" value="{{ old('received', number_format($sum / 100, 2, '.', '')) }}"></label>
        <div class="du beza" data-beza><span>{{ __('Courier fee') }}</span><span><small></small> <strong>RM0.00</strong></span></div>
        <label class="md">{{ __('Date received') }}<input type="date" name="received_on" required max="{{ today()->toDateString() }}" value="{{ old('received_on', today()->toDateString()) }}"></label>
        <label class="md"><span>{{ __('Reference') }} <small>{{ __('(optional)') }}</small></span><input name="ref" maxlength="100" value="{{ old('ref') }}"></label>
        <button class="bt h besar"><x-ico n="ok" />{{ __('Save payment') }}</button>
    </form>
    @endif
</div>
</x-layout>
