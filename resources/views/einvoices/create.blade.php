<x-layout :title="__('e-Invoice for #:n', ['n' => $o->number])" at="einvoices" :back="route('orders.show', $o)">
<form method="post" class="gm ei-f">@csrf
<div class="gl">
    @if ($req)<section class="kd perlu ei-mt"><i><x-ico n="orang" s="22" /></i><div><strong>{{ __('The buyer filled in these details') }}</strong><p>{{ $req->status === 'ready' ? __('Approved. It goes out by itself once the order is paid.') : __('Asked on :d. Check them, then send.', ['d' => bila($req->asked_at)]) }}</p></div><button type="button" class="bt x" data-buka="p-tolak"><x-ico n="silang" />{{ __('Decline') }}</button></section>@endif
    @if ($old)<p class="nota-kos"><x-ico n="amaran" s="18" /><span>{{ __('LHDN rejected the last one: :why', ['why' => $old->why() ?: '-']) }}</span></p>@endif
    @include('einvoices.borang', ['awam' => false])
</div>
<section class="kd ringkas"><h2>{{ __('Order #:n', ['n' => $o->number]) }}</h2>
    @include('ask.isi')
    <button class="bt h besar"><x-ico n="hantar" />{{ __('Send to LHDN') }}</button>
    <p class="kelabu">{{ __('You can cancel it within 72 hours if something is wrong.') }}</p></section>
</form>
@if ($req)<x-panel id="p-tolak" :title="__('Decline this request?')"><form method="post" action="{{ route('einvoices.decline', $o) }}">@csrf
    <p>{{ __('The sale goes into the monthly e-Invoice instead. The buyer can fix the details and ask again.') }}</p>
    <label class="md">{{ __('Reason for the buyer') }}<input name="reason" required maxlength="200" value="{{ old('reason') }}" placeholder="{{ __('Example: the company name does not match the TIN') }}"></label>
    <div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="kiri" />{{ __('Keep it') }}</button><button class="bt m"><x-ico n="silang" />{{ __('Decline') }}</button></div></form></x-panel>@endif
</x-layout>
