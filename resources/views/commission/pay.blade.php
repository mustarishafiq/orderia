@php($n = $orders->count())
<x-layout :title="__('Pay commission')" at="commission" :back="route('commission.show', $s)">
<div class="gm km-g">
    <section class="kd jadual-kd"><div class="kh"><h2>{{ trans_choice(':n order in this payment|:n orders in this payment', $n, ['n' => number_format($n)]) }}</h2><form class="tapisan2"><select name="until" data-hantar aria-label="{{ __('Which orders') }}"><option value="">{{ __('Everything ready') }}</option><option value="last" @selected($last)>{{ __('Delivered up to :d', ['d' => tarikh(today()->startOfMonth()->subDay())]) }}</option></select></form></div>
        @if ($n)
        <div class="tb th tb-ko" aria-hidden="true"><span>{{ __('Order') }}</span><span>{{ __('Date') }}</span><span>{{ __('Products') }}</span><span>{{ __('Status') }}</span><span>{{ __('Commission') }}</span></div>
        @include('commission.baris', ['orders' => $orders->take(100), 'baki' => true])
        @if ($n > 100)<p class="lagi kelabu">{{ __('and :n more orders', ['n' => number_format($n - 100)]) }}</p>@endif
        @else<div class="kosong besar"><x-ico n="ok" s="40" /><strong>{{ __('Nothing to pay right now.') }}</strong>@if ($wait)<p>{{ __('Commission is ready once the parcel arrives and the money is in.') }}</p>@endif</div>@endif
    </section>
    @if ($n)
    <form class="kd ringkas borang2" method="post" data-komisen="{{ $sum }}">@csrf<input type="hidden" name="expected" value="{{ $sum }}"><input type="hidden" name="token" value="{{ old('token', Str::random(32)) }}"><input type="hidden" name="until" value="{{ $last ? 'last' : '' }}">
        <div class="nk"><x-muka :u="$s->face()" s="42" /><div><strong>{{ $s->name }}</strong><span class="kelabu">{{ $s->account ? trim($s->bank.' '.trim(chunk_split($s->account, 4, ' '))) : __('No bank account saved') }}</span></div></div>
        <div class="du"><span>{{ __('Commission') }}</span><strong>{{ rm($sum) }}</strong></div>
        @if ($sum < 0)<p class="nota-kos"><x-ico n="amaran" s="18" /><span>{{ __('Returned orders are worth more than the new commission. Wait for more orders, and the difference is taken from the next payment.') }}</span></p>
        @else
        @if ($full)<p class="nota-kos"><x-ico n="amaran" s="18" /><span>{{ __('One payment covers up to :n orders. The rest stay ready for the next one.', ['n' => number_format($n)]) }}</span></p>@endif
        <label class="md"><span>{{ __('Bonus or deduction (RM)') }} <small>{{ __('(optional)') }}</small></span><input name="extra" inputmode="text" pattern="-?[0-9]+(\.[0-9]{1,2})?" placeholder="{{ __('50, or -20 to deduct') }}" autocomplete="off" value="{{ old('extra') }}"></label>
        <label class="md" data-sebab-k @unless (old('extra')) hidden @endunless><span>{{ __('What is it for?') }} <small>{{ __('(shown on the slip)') }}</small></span><input name="extra_note" maxlength="100" value="{{ old('extra_note') }}"></label>
        <div class="du besar"><strong>{{ __('Total to pay') }}</strong><strong data-bayar-k>{{ rm($sum) }}</strong></div>
        <label class="md">{{ __('Date paid') }}<input type="date" name="paid_on" required max="{{ today()->toDateString() }}" value="{{ old('paid_on', today()->toDateString()) }}"></label>
        <label class="md"><span>{{ __('Reference') }} <small>{{ __('(optional)') }}</small></span><input name="ref" maxlength="100" value="{{ old('ref') }}"></label>
        <p class="kelabu">{{ __('Transfer the money from your own bank first. Orderia only keeps the record.') }}</p>
        <button class="bt h besar"><x-ico n="ok" />{{ __('Save payment') }}</button>
        @endif
    </form>
    @endif
</div>
</x-layout>
