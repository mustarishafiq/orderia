@php($admin = Gate::check('admin'))
@php($q = $m->isCurrentMonth() ? [] : ['month' => $m->format('Y-m')])
<x-layout :title="$admin ? $s->name : __('My commission')" at="commission" :back="$admin ? route('commission', $q) : null">
<section class="kd profil">
    <x-muka :u="$s->face()" s="56" /><div><h2>{{ $s->name }}@unless ($s->active) <span class="st">{{ __('Closed') }}</span>@endunless</h2><span class="kelabu">{{ $s->kindName() }}, {{ $s->rateText($team) }}</span>@if ($s->phone)<span class="kelabu">{{ nomborTelefon($s->phone) }}</span>@endif</div>
    <dl class="tiga-n km-d"><div><dt>{{ __('Waiting') }}</dt><dd>{{ rm($f->waiting) }}</dd></div><div @class(['ka' => $f->ready >= 0, 'gagal' => $f->ready < 0])><dt>{{ $f->ready < 0 ? __('To be taken back') : __('Ready to pay') }}</dt><dd>{{ rm(abs($f->ready)) }}</dd></div></dl>
    <div class="tindak km-t">@if ($admin && $f->ready > 0)<a class="bt h" href="{{ route('commission.pay', $s) }}"><x-ico n="duit" />{{ __('Pay commission') }}</a>@endif @if ($s->phone && $admin)<a class="bt" href="https://wa.me/{{ $s->phone }}" target="_blank" rel="noopener"><x-ico n="wa" /><span>WhatsApp</span></a>@endif @if ($admin)<button type="button" class="bt" data-buka="p-ubah"><x-ico n="ubah" /><span>{{ __('Edit') }}</span></button>@endif</div>
</section>
@if ($f->ready < 0)<p class="nota-kos"><x-ico n="amaran" s="18" /><span>{{ __('Orders were returned after their commission was paid. The difference is taken from the next payment.') }}</span></p>@endif
<div class="g2">
    <section class="kd jadual-kd">
        <nav class="tabs" aria-label="{{ __('Orders') }}"><a href="{{ route('commission.show', [$s] + $q) }}" @if ($tab === 'month') aria-current="page" @endif>{{ __('By month') }}</a><a href="{{ route('commission.show', [$s, 'tab' => 'ready']) }}" @if ($tab === 'ready') aria-current="page" @endif>{{ __('Ready to pay') }}<em>{{ number_format($n['ready']) }}</em></a><a href="{{ route('commission.show', [$s, 'tab' => 'waiting']) }}" @if ($tab === 'waiting') aria-current="page" @endif>{{ __('Waiting') }}<em>{{ number_format($n['waiting']) }}</em></a></nav>
        @if ($tab === 'month')
        <div class="tempoh km-w">@include('commission.bulan')<a class="bt eksp" href="{{ route('commission.orders', [$s, 'month' => $m->format('Y-m')]) }}"><x-ico n="turun" /><span>{{ __('Export') }}</span></a></div>
        <dl class="tiga-n km-m"><div><dt>{{ __('Orders') }}</dt><dd>{{ number_format($f->n) }}</dd></div><div><dt>{{ __('Sales') }}</dt><dd>{{ rm($f->sales) }}</dd></div><div class="ka"><dt>{{ __('Commission') }}</dt><dd>{{ rm($f->commission) }}</dd></div></dl>
        @endif
        @if ($orders->isNotEmpty())<div class="tb th tb-ko" aria-hidden="true"><span>{{ __('Order') }}</span><span>{{ __('Date') }}</span><span>{{ __('Products') }}</span><span>{{ __('Status') }}</span><span>{{ __('Commission') }}</span></div>
        @include('commission.baris', ['baki' => $tab !== 'month'])
        @else<div class="kosong besar"><x-ico n="order" s="38" /><strong>{{ $tab === 'ready' ? __('Nothing to pay right now.') : ($tab === 'waiting' ? __('No commission is waiting.') : __('No orders in this month.')) }}</strong>@if ($tab === 'ready' && $n['waiting'])<p>{{ __('Commission is ready once the parcel arrives and the money is in.') }}</p>@endif</div>@endif
        {{ $orders->links('pager') }}
    </section>
    <div class="gl">
        @if ($admin && ! $s->isStaff() && $s->active)
        @php($u = $s->user)
        <section class="kd" id="login"><h2>{{ __('Agent login') }}</h2>
            @if ($i = session('invite'))<div class="jemput"><strong>{{ __('Send this link to :n', ['n' => $i['name']]) }}</strong><p>{{ __('It works once and expires in 7 days.') }}</p><div><input readonly value="{{ $i['url'] }}" aria-label="{{ __('Invite link') }}"><button type="button" class="bt h" data-salin="{{ $i['url'] }}"><x-ico n="salin" /><span>{{ __('Copy') }}</span></button></div>@if ($s->phone)<a class="bt" href="https://wa.me/{{ $s->phone }}?text={{ rawurlencode(__('Hi :n, use this link to set up your :shop agent login: :url', ['n' => $s->name, 'shop' => $team->name, 'url' => $i['url']])) }}" target="_blank" rel="noopener"><x-ico n="wa" />{{ __('Send by WhatsApp') }}</a>@endif</div>@endif
            @if ($u?->active)<div class="nk gd-o"><i class="ikon-g"><x-ico :n="$u->email ? 'ok' : 'jam'" s="21" /></i><div><strong>{{ $u->email ? __('Can log in') : __('Has not joined yet') }}</strong><span class="kelabu">{{ $u->email ?? __('Waiting for the agent to open the link') }}</span></div></div>
            <div class="tindak lg-b"><form method="post" action="{{ route('sellers.login', $s) }}">@csrf<button class="bt"><x-ico n="sambung" />{{ __('New link') }}</button></form><button type="button" class="bt x" data-buka="p-tutup"><x-ico n="silang" />{{ __('Turn off login') }}</button></div>
            @else<p class="kelabu">{{ $u ? __('The login is off. Their orders and commission are still here.') : __('They can enter orders and see only their own orders and commission.') }}</p><form method="post" action="{{ route('sellers.login', $s) }}" class="tindak">@csrf<button class="bt h"><x-ico n="sambung" />{{ $u ? __('Turn on again') : __('Give login') }}</button></form>@endif
        </section>
        @endif
        <section class="kd"><h2>{{ __('Payments') }}</h2><div class="baris">@forelse ($payouts as $p)<a class="km-p" href="{{ route('commission.payment', $p) }}"><i class="ikon-g"><x-ico n="duit" s="20" /></i><span><strong>{{ tarikh($p->paid_on) }}</strong><small>{{ trans_choice(':n order|:n orders', $p->orders, ['n' => number_format($p->orders)]) }}</small></span><b>{{ rm($p->total()) }}</b><x-ico n="kanan" s="16" /></a>@empty<p class="kelabu">{{ __('No commission paid yet.') }}</p>@endforelse</div></section>
        @if ($s->account || $s->bank)<section class="kd"><h2>{{ __('Bank account') }}</h2><dl class="butir"><dt>{{ __('Bank') }}</dt><dd>{{ $s->bank ?: '-' }}</dd><dt>{{ __('Account') }}</dt><dd>{{ $s->account ? trim(chunk_split($s->account, 4, ' ')) : '-' }}</dd></dl></section>@endif
    </div>
</div>
@if ($admin)
<x-panel id="p-ubah" :title="__('Edit seller')" wide><form method="post" action="{{ route('sellers.update', $s) }}">@csrf @method('put')<x-penjual-form :s="$s" :staff="$s->user?->isAgent() ? collect() : $staff" :usual="\App\Support\Commission::say(\App\Support\Commission::usual($team))" />
    <label class="suis"><input type="checkbox" name="active" value="1" @checked($s->active)><span>{{ __('Can be chosen for new orders') }}</span></label><p class="kelabu petua">{{ __('A new rate is used for new orders only.') }}</p>
    <div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="silang" />{{ __('Close') }}</button><button class="bt h"><x-ico n="ok" />{{ __('Save') }}</button></div></form></x-panel>
@if ($s->user?->isAgent() && $s->user->active)<x-panel id="p-tutup" :title="__('Turn off this login?')"><form method="post" action="{{ route('sellers.logout', $s) }}">@csrf @method('delete')<p>{{ __(':n will be logged out straight away. Their orders and commission stay in the shop.', ['n' => $s->name]) }}</p><div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="kiri" />{{ __('Keep it on') }}</button><button class="bt m"><x-ico n="silang" />{{ __('Turn off login') }}</button></div></form></x-panel>@endif
@endif
</x-layout>
