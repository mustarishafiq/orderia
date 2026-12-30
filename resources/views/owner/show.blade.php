@php
    use App\Support\Sub;
    $warna = ['free' => 's-off', 'trial' => 'o-ready', 'active' => 'b-ok', 'grace' => 's-low', 'locked' => 's-out'];
    $wa = $t->phone ?: null;
    $guna = [['order', __('Orders, last 30 days'), $used['orders'], $s->plan?->orders], ['orang', __('Staff logins'), $used['staff'], $s->plan?->staff], ['kedai', __('Marketplace shops'), $used['shops'], $s->plan?->shops]];
    $sendiri = $t->id === auth()->user()->team_id;
@endphp
<x-layout :title="$t->name" at="owner" :back="route('owner')">
<section @class(['kd', 'la-s', 'la-x' => $s->locked() || $s->state === 'grace'])>
    <div class="la-a"><i><x-ico n="mahkota" s="26" /></i><div><span class="st {{ $t->blocked_at ? 's-out' : $warna[$s->state] }}">{{ $t->blocked_at ? __('Paused') : $s->name() }}</span><h2>{{ $t->blocked_at ? __('Nobody can log in') : ($s->plan?->name ?? ($s->state === 'free' ? __('Free, no limits') : __('No plan yet'))) }}</h2><p>{{ $s->end ? ($s->end->isFuture() ? __('Until :d', ['d' => tarikh(Sub::last($s->end))]) : __('Ended on :d', ['d' => tarikh(Sub::last($s->end))])) : __('Joined :d', ['d' => tarikh($t->created_at)]) }}</p></div></div>
    <ul class="la-g">@foreach ($guna as [$i, $n, $v, $had])<li @class(['lebih' => $had !== null && $v > $had])><span><x-ico :n="$i" s="18" />{{ $n }}</span><strong>{{ number_format($v) }}<small>{{ $had === null ? __('no limit') : __('of :n', ['n' => number_format($had)]) }}</small></strong>@if ($had !== null)<b aria-hidden="true"><i style="width: {{ min(100, $had ? round($v / $had * 100) : 100) }}%"></i></b>@endif</li>@endforeach</ul>
</section>
<div class="g2 la-o">
<section class="kd jadual-kd"><div class="la-h kh"><h2>{{ __('Payments') }}</h2><button type="button" class="bt l" data-buka="p-rekod"><x-ico n="tambah" />{{ __('Add time') }}</button></div>
    @forelse ($bills as $b)<div class="la-b"><i><x-ico :n="$b->how === 'gift' ? 'tag' : ($b->how === 'bank' ? 'bank' : (\App\Models\Payment::METHOD_ICONS[$b->method ?? 'other'] ?? 'kad'))" s="21" /></i><div><strong>{{ $b->plan_name }}, {{ $b->length() }}</strong><span class="kelabu">{{ $b->from_at ? tarikh($b->from_at).' - '.tarikh(Sub::last($b->end())) : __('The amount is different') }}</span>@if ($b->note)<span class="kelabu">{{ $b->note }}</span>@endif</div><div class="hujung"><strong>{{ $b->how === 'gift' ? __('Free') : rm($b->amount) }}</strong><small class="kelabu">{{ tarikh($b->paid_at) }}</small></div>@if ($b->number)<a class="bt rk" href="{{ route('owner.receipt', $b->id) }}" target="_blank"><x-ico n="cetak" /><span>{{ __('Receipt') }}</span></a>@endif</div>
    @empty<div class="kosong"><x-ico n="invois" s="34" /><strong>{{ __('No payments yet') }}</strong></div>@endforelse
</section>
<div class="gl">
    <section class="kd"><h2>{{ __('Admins') }}</h2><div class="baris">@foreach ($admin as $a)<div class="pr"><span class="muka w{{ $a->id % 5 }}" style="--s: 42px" aria-hidden="true">{{ inisial($a->name) }}</span><div><strong>{{ $a->name }}</strong><span class="kelabu la-e">{{ $a->email }}</span></div>@if ($a->email)<a class="bt x-ik" href="mailto:{{ $a->email }}" aria-label="{{ __('Email :n', ['n' => $a->name]) }}"><x-ico n="mel" /></a>@endif</div>@endforeach</div>
        @if ($wa)<a class="bt la-w1" href="https://wa.me/{{ $wa }}" target="_blank" rel="noopener"><x-ico n="wa" />{{ nomborTelefon($wa) }}</a>@endif</section>
    <section class="kd"><h2>{{ __('Terms') }}</h2><p class="kelabu">{{ $t->sub === 'free' ? __('This shop is free with no limits.') : __('This shop follows its free trial and payments.') }}</p>
        <div class="by-2"><button type="button" class="bt" data-buka="p-syarat"><x-ico n="ubah" />{{ __('Edit') }}</button>@if (! $sendiri)<button type="button" class="bt {{ $t->blocked_at ? 'l' : 'x' }}" data-buka="p-henti"><x-ico :n="$t->blocked_at ? 'main' : 'silang'" />{{ $t->blocked_at ? __('Open again') : __('Pause') }}</button>@endif</div></section>
</div>
</div>
<x-panel id="p-rekod" :title="__('Add time')"><form method="post" action="{{ route('owner.record', $t) }}">@csrf
    <div class="tiga la-2"><label><input type="radio" name="how" value="bank" @checked(old('how', 'bank') === 'bank')><i class="ka"><x-ico n="bank" /></i>{{ __('Bank transfer') }}</label><label><input type="radio" name="how" value="gift" @checked(old('how') === 'gift')><i class="kc"><x-ico n="tag" /></i>{{ __('Free time') }}</label></div>
    <div class="medan2"><label class="md">{{ __('Plan') }}<select name="plan">@foreach ($plans as $p)<option value="{{ $p->id }}" @selected((int) old('plan', $s->plan?->id ?? $t->wants_plan_id) === $p->id)>{{ $p->name }}, {{ rm($p->month) }}</option>@endforeach</select></label>
        <label class="md">{{ __('Months') }}<input name="months" type="number" inputmode="numeric" min="1" max="36" required value="{{ old('months', 1) }}"></label>
        <label class="md pj la-rm">{{ __('Amount received (RM)') }}<input name="amount" inputmode="decimal" pattern="[0-9]+(\.[0-9]{1,2})?" value="{{ old('amount') }}"></label>
        <label class="md pj"><span>{{ __('Note') }} <small>{{ __('(optional)') }}</small></span><input name="note" maxlength="200" value="{{ old('note') }}"></label></div>
    <p class="kelabu">{{ __('The same or a smaller plan starts after the current one. A bigger plan starts now.') }}</p>
    <div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="silang" />{{ __('Close') }}</button><button class="bt h"><x-ico n="ok" />{{ __('Save') }}</button></div></form></x-panel>
<x-panel id="p-syarat" :title="__('Terms')"><form method="post" action="{{ route('owner.terms', $t) }}">@csrf @method('put')
    <div class="tiga la-2"><label><input type="radio" name="sub" value="plan" @checked(old('sub', $t->sub) === 'plan')><i class="ka"><x-ico n="mahkota" /></i>{{ __('Follows a plan') }}</label><label><input type="radio" name="sub" value="free" @checked(old('sub', $t->sub) === 'free')><i class="kc"><x-ico n="tag" /></i>{{ __('Always free') }}</label></div>
    <label class="md la-tr">{{ __('Last day of the free trial') }}<input type="date" name="trial" value="{{ old('trial', $t->trial_ends_at ? Sub::last($t->trial_ends_at)->format('Y-m-d') : today()->addDays($o->trial_days)->format('Y-m-d')) }}"></label>
    <div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="silang" />{{ __('Close') }}</button><button class="bt h"><x-ico n="ok" />{{ __('Save') }}</button></div></form></x-panel>
@if (! $sendiri)<x-panel id="p-henti" :title="$t->blocked_at ? __('Open this shop again?') : __('Pause this shop?')"><form method="post" action="{{ route('owner.pause', $t) }}">@csrf<p>{{ $t->blocked_at ? __('Everyone there can log in again.') : __('Everyone there is logged out, the online shop closes and marketplace orders stop coming in. No data is deleted.') }}</p><div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="kiri" />{{ __('Back') }}</button><button class="bt {{ $t->blocked_at ? 'h' : 'm' }}"><x-ico :n="$t->blocked_at ? 'main' : 'silang'" />{{ $t->blocked_at ? __('Open again') : __('Pause') }}</button></div></form></x-panel>@endif
</x-layout>
