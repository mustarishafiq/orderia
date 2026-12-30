@php
    use App\Support\Sub;
    $nada = ['free' => 'b-ok', 'trial' => 'o-ready', 'active' => 'b-ok', 'grace' => 's-out', 'locked' => 's-out'][$s->state];
    $akhir = $s->end ? tarikh(Sub::last($s->end)) : '';
    $nanti = $s->live->first(fn ($b) => $b->from_at->isFuture() && $b->plan_id !== $s->plan?->id);
    [$tajuk, $ayat] = match (true) {
        $t->blocked_at !== null => [__('This shop is paused'), __('Contact :app support.', ['app' => config('app.name')])],
        $s->state === 'free' => [__('Free, no limits'), __('This shop does not pay for :app.', ['app' => config('app.name')])],
        $s->state === 'trial' => [trans_choice(':n day of free trial left|:n days of free trial left', $s->days(), ['n' => $s->days()]), __('Every feature is open until :d. Choose a plan now and the days you have left are kept.', ['d' => $akhir])],
        $s->state === 'active' => [$s->plan->name, $nanti ? __('Moves to :p on :d. Paid until :e.', ['p' => $nanti->plan_name, 'd' => tarikh($nanti->from_at), 'e' => $akhir]) : __('Paid until :d. Nothing is charged by itself.', ['d' => $akhir])],
        $s->state === 'grace' => [__('Your plan has ended'), __('Everything still works until :d. Pay before then so orders keep coming in.', ['d' => tarikh(Sub::last($s->lock))])],
        default => [__('Read only for now'), __('Everything is still here to open and download. Pay to add orders again.')],
    };
    $guna = [['order', __('Orders, last 30 days'), $used['orders'], $s->plan?->orders], ['orang', __('Staff logins'), $used['staff'], $s->plan?->staff], ['kedai', __('Marketplace shops'), $used['shops'], $s->plan?->shops]];
    $mahu = $t->wants_plan_id;
@endphp
<x-layout :title="__('Your plan')" at="billing" :back="route('settings')">
@if ($tunggu)<div class="by-t la-t" role="status"><i aria-hidden="true"></i><div><strong>{{ __('Checking your payment') }}</strong><span>{{ __('Banks can take a minute. This page updates by itself.') }}</span></div></div>@endif
<section @class(['kd', 'la-s', 'la-x' => in_array($s->state, ['grace', 'locked'], true)])>
    <div class="la-a"><i><x-ico n="mahkota" s="26" /></i><div><span class="st {{ $nada }}">{{ $s->name() }}</span><h2>{{ $tajuk }}</h2><p>{{ $ayat }}</p></div></div>
    <ul class="la-g">@foreach ($guna as [$i, $n, $v, $had])<li @class(['lebih' => $had !== null && $v > $had])><span><x-ico :n="$i" s="18" />{{ $n }}</span><strong>{{ number_format($v) }}<small>{{ $had === null ? __('no limit') : __('of :n', ['n' => number_format($had)]) }}</small></strong>@if ($had !== null)<b aria-hidden="true"><i style="width: {{ min(100, $had ? round($v / $had * 100) : 100) }}%"></i></b>@endif</li>@endforeach</ul>
</section>
@if ($plans->isNotEmpty() && ! $t->blocked_at)
<form class="la-p" action="{{ route('billing.checkout') }}">
    <div class="la-k"><div><h2>{{ $s->state === 'active' ? __('Renew or change plan') : __('Choose a plan') }}</h2><p class="kelabu">{{ __('Every plan has every feature. Only the limits differ.') }}</p></div><x-pelan-tempoh :plans="$plans" :m="$s->now?->months === 12 ? 12 : 1" /></div>
    <div class="pl-g">@foreach ($plans as $i => $x)
        @php($kecil = Sub::tooSmall($x, $used))
        @php($sama = $s->plan?->id === $x->id)
        <x-pelan-kad :p="$x" :i="$i" :kini="$sama && $s->state === 'active'">
            @if ($kecil)<p class="pl-n"><x-ico n="amaran" s="17" />{{ $kecil }}</p>@endif
            <button @class(['bt', 'h' => $sama || (! $s->plan && $mahu === $x->id), 'l' => ! $sama && ! (! $s->plan && $mahu === $x->id)]) name="plan" value="{{ $x->id }}" @disabled($kecil) @if (! $x->year) data-bulan @endif><x-ico :n="$sama ? 'semula' : 'ok'" />{{ $sama ? __('Renew') : ($s->state === 'active' ? __('Move to :p', ['p' => $x->name]) : __('Choose :p', ['p' => $x->name])) }}</button>
        </x-pelan-kad>
    @endforeach</div>
</form>
@endif
@if ($s->locked())<a class="kd xe-l" href="{{ route('export') }}"><i class="ikon-g w-hi"><x-ico n="turun" s="21" /></i><span><strong>{{ __('Export all data') }}</strong><small>{{ __('Your data is yours. You can take it out even after the plan has ended.') }}</small></span><x-ico n="kanan" s="16" /></a>@endif
@if ($s->state !== 'free' || $bills->isNotEmpty())
<section class="kd jadual-kd"><h2 class="la-h">{{ __('Payments and receipts') }}</h2>
    @forelse ($bills as $b)<div class="la-b"><i><x-ico :n="$b->how === 'bank' ? 'bank' : (\App\Models\Payment::METHOD_ICONS[$b->method ?? 'other'] ?? 'kad')" s="21" /></i><div><strong>{{ $b->plan_name }}, {{ $b->length() }}</strong><span class="kelabu">{{ $b->isStuck() ? __('The amount is different. We will contact you.') : ($b->from_at ? tarikh($b->from_at).' - '.tarikh(Sub::last($b->until_at)) : bila($b->paid_at)) }}</span></div><div class="hujung"><strong>{{ rm($b->amount) }}</strong><small class="kelabu">{{ tarikh($b->paid_at) }}</small></div>@if ($b->number)<a class="bt rk" href="{{ route('billing.receipt', $b) }}" target="_blank"><x-ico n="cetak" /><span>{{ __('Receipt') }}</span></a>@endif</div>
    @empty<div class="kosong"><x-ico n="invois" s="34" /><strong>{{ __('No payments yet') }}</strong><p>{{ __('Your receipts are kept here.') }}</p></div>@endforelse
</section>
@endif
</x-layout>
