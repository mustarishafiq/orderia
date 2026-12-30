<x-awam :title="__('Request an e-Invoice')" :t="$t" sempit>
<section class="kd aw-c">
    <i class="aw-i"><x-ico n="invois" s="28" /></i>
    <h1>{{ __('Request an e-Invoice') }}</h1>
    <p class="kelabu">{{ $number ? __('Confirm the phone number used for order #:n.', ['n' => $number]) : __('Enter the order number and the phone number used for the order.') }}</p>
    <form method="post" action="{{ route('ask', $l->code) }}">@csrf
        <label class="md">{{ __('Order number') }}<input name="number" required maxlength="20" inputmode="numeric" autocomplete="off" value="{{ old('number', $number) }}" @if (! $number) autofocus @endif></label>
        <label class="md">{{ __('Phone number') }}<input name="phone" type="tel" required maxlength="25" inputmode="tel" autocomplete="tel" placeholder="012-345 6789" value="{{ old('phone') }}" @if ($number) autofocus @endif></label>
        <button class="bt h besar"><x-ico n="cari" />{{ __('Find my order') }}</button></form>
</section>
<p class="kelabu aw-n">{{ __('Bought on Shopee, TikTok Shop or Lazada? Ask for the e-Invoice in that app.') }}</p>
</x-awam>
