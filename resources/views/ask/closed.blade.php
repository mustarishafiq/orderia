<x-awam :title="__('e-Invoice')" :t="$t" sempit>
<section class="kd aw-c">
    <i class="aw-i kn"><x-ico n="jam" s="28" /></i>
    <h1>{{ __('Requests are closed for now') }}</h1>
    <p class="kelabu">{{ __('Contact the shop to ask for an e-Invoice.') }}</p>
    @if ($t->phone)<a class="bt h besar" href="https://wa.me/{{ $t->phone }}" target="_blank" rel="noopener"><x-ico n="wa" />{{ __('WhatsApp the shop') }}</a>@endif
</section>
</x-awam>
