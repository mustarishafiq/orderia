@php([$t, $w] = $s->result())
<x-layout :title="__('Shift :d', ['d' => tarikh($s->created_at)])" at="counter" :back="$s->live ? route('counter', ['shift' => $s->id]) : route('counter.shifts')">
<section class="kd kn-kp"><i class="ikon-g"><x-ico n="kaunter" s="24" /></i>
    <div><h2>{{ $many ? $s->warehouse->name : __('Counter') }}</h2><p class="kelabu">{{ $s->closed_at ? __('Opened by :a, :t. Closed by :b, :u.', ['a' => $s->user?->name ?? '-', 't' => bila($s->created_at), 'b' => $s->closer?->name ?? '-', 'u' => $s->closed_at->isSameDay($s->created_at) ? $s->closed_at->format('H:i') : bila($s->closed_at)]) : __('Opened by :a, :t.', ['a' => $s->user?->name ?? '-', 't' => bila($s->created_at)]) }}</p></div>
    <span class="st {{ $w }}">{{ $t }}</span>
    <div class="tindak">@if ($s->live)<button class="bt h" data-buka="p-tutup"><x-ico n="ok" />{{ __('Close shift') }}</button><button class="bt" data-buka="p-tunai"><x-ico n="duit" />{{ __('Cash in/out') }}</button>@endif<a class="bt" href="{{ route('counter.print', $s) }}" target="_blank" data-resit><x-ico n="cetak" />{{ __('Print report') }}</a></div></section>
<div class="g2">
    <div class="gl">
        <section class="kd"><h2>{{ __('Sales by payment') }}</h2>
            <div class="kn-j">@foreach ($sum->pay as $k => $x)<div @class(['tiada' => ! $x->n])><i class="k{{ \App\Support\TillDesk::PAY[$k][1] }}"><x-ico :n="\App\Support\TillDesk::PAY[$k][0]" s="20" /></i><span><small>{{ $x->name }}</small><b>{{ rm($x->rm) }}</b><small class="kelabu">{{ trans_choice(':n sale|:n sales', $x->n, ['n' => number_format($x->n)]) }}</small></span></div>@endforeach</div>
            <div class="du besar kn-jt"><strong>{{ __('Total sales') }}</strong><strong>{{ rm($sum->rm) }}</strong></div></section>
        <section class="kd"><h2>{{ __('Sales in this shift') }}</h2><div class="baris">
            @forelse ($orders as $o)<a class="pr" href="{{ route('orders.show', $o) }}"><x-pic :p="$o->items[0]->product" :name="$o->items[0]->name" s="48" /><div><strong>#{{ $o->number }}</strong><span class="kelabu">{{ $o->created_at->format('H:i') }}, {{ $o->payName() }}</span><span class="kelabu">{{ Str::limit($o->items->map(fn ($i) => "$i->qty x $i->name")->implode(', '), 90) }}</span></div><div class="hujung"><strong>{{ rm($o->due()) }}</strong></div></a>
            @empty<p class="kosong"><x-ico n="order" s="32" /><strong>{{ __('No sales yet.') }}</strong></p>@endforelse</div>{{ $orders->links('pager') }}</section>
    </div>
    <div class="gl">
        <section class="kd"><h2>{{ __('Cash in the till') }}</h2><div class="kn-l">
            <div class="du"><span>{{ __('Starting cash') }}</span><span>{{ rm($s->opening) }}</span></div><div class="du"><span>{{ __('Cash sales') }}</span><span>{{ rm($sum->cash) }}</span></div>
            @if ($sum->in)<div class="du"><span>{{ __('Cash put in') }}</span><span>{{ rm($sum->in) }}</span></div>@endif @if ($sum->out)<div class="du"><span>{{ __('Cash taken out') }}</span><span>{{ rm(-$sum->out) }}</span></div>@endif @if ($sum->refund)<div class="du"><span>{{ __('Refunds') }}</span><span>{{ rm(-$sum->refund) }}</span></div>@endif
            <div class="du besar"><strong>{{ __('Should be') }}</strong><strong>{{ rm($s->live ? $sum->expected : $s->expected) }}</strong></div>
            @unless ($s->live)<div class="du"><span>{{ __('Counted') }}</span><strong>{{ rm($s->counted) }}</strong></div><div class="du"><span>{{ __('Difference') }}</span><span class="st {{ $w }}">{{ $t }}</span></div>@endunless</div>
            @if ($s->note)<p class="catat jarak-a">{{ $s->note }}</p>@endif</section>
        @if ($s->moves->isNotEmpty())
        <section class="kd"><h2>{{ __('Cash in and out') }}</h2><div class="baris">@foreach ($s->moves as $m)<div class="pr"><i class="ikon-g {{ $m->kind === 'in' ? 'w-hi' : 'w-me' }}"><x-ico :n="['in' => 'turun', 'out' => 'naik', 'refund' => 'pulang'][$m->kind]" s="20" /></i><div><strong>{{ $m->note ?: $m->kindName() }}</strong><span class="kelabu">@if ($m->ret)<a class="ln" href="{{ route('returns.show', $m->ret) }}">#{{ $m->ret->order->number }}</a>, @endif{{ $m->user?->name ?? '-' }}, {{ $m->created_at->isSameDay($s->created_at) ? $m->created_at->format('H:i') : bila($m->created_at) }}</span></div><strong>{{ rm($m->signed()) }}</strong></div>@endforeach</div></section>
        @endif
    </div>
</div>
@if ($s->live)
<x-panel id="p-tunai" :title="__('Cash in or out')"><form method="post" action="{{ route('counter.cash', $s) }}">@csrf<input type="hidden" name="token" value="{{ Str::random(32) }}">
    <div class="kn-c dua2">@foreach (['out' => ['naik', 'b', __('Take out')], 'in' => ['turun', 'a', __('Put in')]] as $k => [$i, $c, $n])<label><input type="radio" name="kind" value="{{ $k }}" @checked(old('kind', 'out') === $k)><i class="k{{ $c }}"><x-ico :n="$i" s="22" /></i><span>{{ $n }}</span></label>@endforeach</div>
    <label class="md">{{ __('Amount (RM)') }}<input name="amount" class="kn-w" required inputmode="decimal" pattern="[0-9]+(\.[0-9]{1,2})?" autocomplete="off" placeholder="0.00" value="{{ old('amount') }}"></label>
    <label class="md">{{ __('What is it for?') }}<input name="note" required maxlength="200" placeholder="{{ __('Example: banked in, bought plastic bags') }}" value="{{ $errors->has('amount') || $errors->has('note') ? old('note') : '' }}"></label>
    <div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="silang" />{{ __('Close') }}</button><button class="bt h"><x-ico n="ok" />{{ __('Save') }}</button></div></form></x-panel>
<x-panel id="p-tutup" :title="__('Close shift')"><form method="post" action="{{ route('counter.close', $s) }}" data-kira-laci="{{ $sum->expected }}">@csrf
    <div class="kn-r"><span>{{ __('Should be in the till') }}</span><b>{{ rm($sum->expected) }}</b></div>
    <label class="md">{{ __('Cash you counted (RM)') }}<input name="counted" class="kn-w" required inputmode="decimal" pattern="[0-9]+(\.[0-9]{1,2})?" autocomplete="off" placeholder="0.00" value="{{ old('counted') }}"></label>
    <div class="kn-r baki2" data-beza hidden><span></span><b></b></div>
    <label class="md"><span>{{ __('Note') }} <small>{{ __('(optional)') }}</small></span><input name="note" maxlength="300" value="{{ $errors->has('counted') ? old('note') : '' }}"></label>
    <p class="kelabu">{{ __('No more sales can be added to this shift after it closes.') }}</p>
    <div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="kiri" />{{ __('Back') }}</button><button class="bt h"><x-ico n="ok" />{{ __('Close shift') }}</button></div></form></x-panel>
@endif
</x-layout>
