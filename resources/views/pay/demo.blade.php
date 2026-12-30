<x-awam :title="__('Sample bank')" :t="$t" sempit>
<section class="kd by-k">
    <h1>{{ __('Sample bank') }}</h1>
    <p class="nota-kos"><x-ico n="amaran" s="18" /><span>{{ __('For trying Orderia only. No money moves, so do not enter any bank details.') }}</span></p>
    <p class="by-rm"><small>{{ __('Order #:n', ['n' => $o->number]) }}</small><strong>{{ rm($p->amount) }}</strong></p>
    <form method="post">@csrf
        <div class="bayar">@foreach (['fpx' => 'a', 'card' => 'b', 'qr' => 'c', 'wallet' => 'a'] as $v => $w)<label><input type="radio" name="how" value="{{ $v }}" @checked($loop->first)><i class="k{{ $w }}"><x-ico :n="\App\Models\Payment::METHOD_ICONS[$v]" s="22" /></i><span><strong>{{ \App\Models\Payment::methodNames()[$v] }}</strong></span><em><x-ico n="ok" s="14" w="3" /></em></label>@endforeach</div>
        <button class="bt h besar"><x-ico n="ok" />{{ __('Pay :rm', ['rm' => rm($p->amount)]) }}</button></form>
    <div class="by-2"><form method="post">@csrf<button class="bt" name="how" value="no"><x-ico n="silang" />{{ __('Decline') }}</button></form><a class="bt" href="{{ route('pay.show', $o->pay_key) }}"><x-ico n="kiri" />{{ __('Go back') }}</a></div>
</section>
</x-awam>
