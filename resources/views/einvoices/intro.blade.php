<x-layout :title="__('e-Invoice')" at="einvoices">
<section class="kd ei-m">
    <div><h2>{{ __('e-Invoices for LHDN, made from your orders') }}</h2>
        <p>{{ __('Orderia joins a month of sales into one e-Invoice, and makes a separate one for buyers who ask.') }}</p>
        @can('admin')<a class="bt h" href="{{ route('einvoice.link') }}"><x-ico n="sambung" />{{ __('Set up e-Invoice') }}</a>@else<p class="kelabu">{{ __('Ask an admin to set this up in Settings.') }}</p>@endcan</div>
    <ol class="cara">
        <li><i><x-ico n="order" /></i><div><strong>{{ __('Own sales only') }}</strong><span class="kelabu">{{ __('Shopee, TikTok Shop and Lazada issue the e-Invoices for their own orders.') }}</span></div></li>
        <li><i><x-ico n="kalendar" /></i><div><strong>{{ __('Once a month') }}</strong><span class="kelabu">{{ __('Sales without a buyer e-Invoice go to LHDN together, by the 7th of the next month.') }}</span></div></li>
        <li><i><x-ico n="pulang" /></i><div><strong>{{ __('Refunds too') }}</strong><span class="kelabu">{{ __('A refund note goes out when money is returned after the e-Invoice.') }}</span></div></li>
    </ol>
</section>
<p class="kelabu">{{ __('LHDN does not require this from businesses with sales under RM3 million a year, but they may join. Check your own case with your tax agent.') }}</p>
</x-layout>
