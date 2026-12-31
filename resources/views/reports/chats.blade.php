@php
    use App\Models\Chat;
    use App\Support\ChatReport;
    use App\Support\Report;
    $beza = fn ($a, $b) => ($u = Report::change($a, $b)) === null ? null : [($u > 0 ? '+' : '').number_format($u).'%', $u >= 0];
    $dulu = fn ($v, $s, $ok) => $v === null || $s === null ? null : [__('Before: :v', ['v' => $s]), $ok];
    $kpi = [
        'chats' => ['chat', __('Chats answered'), number_format($t->chats), $beza($t->chats, $o->chats)],
        'speed' => ['jam', __('Usual wait'), ChatReport::took($t->speed), $dulu($o->speed, ChatReport::took($o->speed), $t->speed <= $o->speed)],
        'quick' => ['ok', __('Within 1 hour'), $t->quick === null ? '-' : $t->quick.'%', $dulu($o->quick, $o->quick.'%', $t->quick >= $o->quick)],
        'orders' => ['order', __('Chat orders'), number_format($t->orders), $beza($t->orders, $o->orders)],
    ];
    $n0 = $dates->count(); $step = (int) ceil($n0 / 7);
    $label = fn ($d) => $rep->byMonth() ? $d->copy()->locale(app()->getLocale())->translatedFormat('M Y') : tarikh($d);
    // Graf masa guna jam bila ada hari yang lambat, supaya nombornya tak panjang.
    $jam = $dates->max('speed') > 3 * 3600;
    $div = ['speed' => $jam ? 3600 : 60];
    $jamN = $c->hours(); $jamMax = max(1, max($jamN)); $sibuk = array_search(max($jamN), $jamN, true);
    $pMax = max(1, $places->max('chats') ?? 1);
@endphp
<x-layout :title="__('Reports')" at="reports">
<section class="kd jadual-kd" data-graf>
    @include('reports.atas')
    <div class="mt n4">@foreach ($kpi as $k => [$i, $n, $v, $u])<button type="button" data-pilih-graf="{{ $k }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}"><span><x-ico :n="$i" s="18" />{{ $n }}</span><b>{{ $v }}</b><small>@if ($u === null){{ __('Nothing to compare yet') }}@else<strong class="{{ $u[1] ? 'naik' : 'turun' }}">{{ $u[0] }}</strong>@endif</small></button>@endforeach</div>
    @if ($t->asked)
    @foreach ($kpi as $k => [, $name])
    @php
        $d0 = $div[$k] ?? 1;
        $grid = $k === 'quick' ? 25 : paksi($dates->max($k) / $d0) / 4;
        $up = $k === 'quick' ? 4 : max(1, (int) ceil($dates->max($k) / $d0 / $grid));
    @endphp
    <div class="graf graf-l" data-graf-isi="{{ $k }}" @unless ($loop->first) hidden @endunless role="img" aria-label="{{ __(':x in each period', ['x' => $name]) }}">
        <div class="gy">@for ($y = $up; $y >= 0; $y--)<span>{{ number_format($grid * $y) }}{{ $k === 'quick' ? '%' : ($k === 'speed' && $y ? ' '.($jam ? __('h') : __('min')) : '') }}</span>@endfor</div>
        <div class="gk"><svg viewBox="0 0 1000 200" preserveAspectRatio="none">@for ($y = 0; $y <= $up; $y++)<path @class(['grid', 'sifar' => $y === $up]) d="M0 {{ round($y / $up * 200, 2) }}H1000"/>@endfor</svg>
            <div class="tiang">@foreach ($dates as $i => $d)<span tabindex="-1"><i style="height: {{ round($d->$k / $d0 / $grid / $up * 100, 2) }}%; bottom: 0"></i><em @class(['kanan' => $i >= $n0 / 2])><b>{{ $label($d->date) }}</b>@foreach ($kpi as $x => [, $nx])<span @class(['ini' => $x === $k])>{{ $nx }} {{ $x === 'speed' ? ChatReport::took($d->speed) : ($x === 'quick' ? ($d->quick === null ? '-' : $d->quick.'%') : number_format($d->$x)) }}</span>@endforeach</em>@if ($i % $step === 0)<small @class(['genap' => $i / $step % 2])>{{ $label($d->date) }}</small>@endif</span>@endforeach</div></div>
        <div class="gx2"></div>
    </div>
    @endforeach
    <p class="kelabu banding">{{ __('Compared with the :n days before, :a to :b.', ['n' => $rep->days(), 'a' => tarikh($old->from), 'b' => tarikh($a->copy()->subDay())]) }}</p>
    @endif
    @if ($wait)<a class="ol-l" href="{{ route('chats') }}"><i class="ikon-g w-ku"><x-ico n="chat" s="20" /></i><span><strong>{{ trans_choice(':n buyer is waiting now|:n buyers are waiting now', $wait, ['n' => number_format($wait)]) }}</strong><small>{{ __('Longest: :t', ['t' => Str::lcfirst($longest->waited($kerja))]) }}</small></span><x-ico n="kanan" s="16" /></a>@endif
</section>
@if (! $t->asked)
<section class="kd"><div class="kosong besar"><x-ico n="chat" s="40" /><strong>{{ __('No chats were answered in this period.') }}</strong><p>{{ __('Choose other dates, or answer a buyer to start.') }}</p></div></section>
@else
<section class="kd jadual-kd">
    <div class="kh"><h2>{{ $admin ? __('By staff') : __('Your chats') }}</h2></div>
    @if ($staff->isNotEmpty())
    <div class="tb th tb-cr" aria-hidden="true"><span>{{ __('Staff') }}</span><span>{{ __('Chats') }}</span><span>{{ __('Usual wait') }}</span><span>{{ __('Within 1 hour') }}</span><span>{{ __('Over 8 hours') }}</span><span>{{ __('Chat orders') }}</span></div>
    @foreach ($staff as $u => $x)
    @php($p = $people[$u] ?? null)
    @php($tunggu = $load[$u] ?? 0)
    <div class="tb tb-cr">
        <div class="nm">@if ($p)<x-muka :u="$p" s="44" />@else<i class="ikon-g w-kl"><x-ico n="telefon" s="21" /></i>@endif<div><strong>{{ $p?->name ?? __('Outside Orderia') }}</strong>@if ($p && $tunggu)<a class="ln" href="{{ route('chats', ['show' => 'mine', 'who' => $u]) }}">{{ trans_choice(':n waiting|:n waiting', $tunggu, ['n' => $tunggu]) }}</a>@else<span class="kelabu">{{ $p ? __('Nobody is waiting') : __('Answered in the WhatsApp or marketplace app') }}</span>@endif</div></div>
        <span class="cr-n"><small>{{ __('Chats') }}</small><b>{{ number_format($x->chats) }}</b></span>
        <span><small>{{ __('Usual wait') }}</small><b>{{ ChatReport::took($x->speed) }}</b></span>
        <span class="cr-q"><small>{{ __('Within 1 hour') }}</small><b>{{ $x->quick }}%</b><i class="bar"><i class="{{ $x->quick >= 80 ? 'q-h' : ($x->quick >= 50 ? 'q-k' : 'q-m') }}" style="width: {{ $x->quick }}%"></i></i></span>
        <span><small>{{ __('Over 8 hours') }}</small><b @class(['turun' => $x->late, 'nol' => ! $x->late])>{{ number_format($x->late) }}</b></span>
        <span class="cr-o"><small>{{ __('Chat orders') }}</small><b>{{ number_format($x->orders) }}</b><em>{{ rm($x->sales) }}</em></span>
    </div>
    @endforeach
    @else<div class="kosong"><x-ico n="chat" s="30" /><p>{{ __('You have not answered a chat in this period.') }}</p></div>@endif
    <p class="lagi kelabu">{{ __('Usual wait is the middle one: half the buyers were answered faster.') }} {{ $kerja->on ? __('Only your opening hours count.') : __('Nights and days off count too.') }} {{ __('The first order within :n days after an answer counts, and goes to whoever answered last.', ['n' => ChatReport::DAYS]) }} @if (! $kerja->on && $admin)<a class="ln" href="{{ route('hours') }}">{{ __('Set opening hours') }}</a>@endif</p>
</section>
<div class="g3">
    <section class="kd"><h2>{{ __('When buyers ask') }}</h2>
        <p class="kelabu cr-s">{{ __('Busiest from :a to :b', ['a' => sprintf('%02d:00', $sibuk), 'b' => sprintf('%02d:00', ($sibuk + 1) % 24)]) }}</p>
        <div class="cr-j" role="img" aria-label="{{ __('Questions by hour of the day') }}">@foreach ($jamN as $h => $n)<span title="{{ sprintf('%02d:00', $h) }}, {{ trans_choice(':n question|:n questions', $n, ['n' => $n]) }}"><i @class(['puncak' => $h === $sibuk]) style="height: {{ round($n / $jamMax * 100, 1) }}%"></i>@if ($h % 6 === 0)<small>{{ sprintf('%02d:00', $h) }}</small>@endif</span>@endforeach</div></section>
    <section class="kd"><h2>{{ __('By shop') }}</h2>
        <div class="baris">@foreach ($places as $k => $x)
            @php($s = $shops[$k] ?? null)
            @php($inf = $k === 'whatsapp' ? config('orderia.channels.whatsapp') : ($s?->info() ?? ['name' => __('Removed shop'), 'mark' => '?', 'color' => '#7a8c8f']))
            <div class="sal"><x-tanda :c="$inf" s="38" /><div><div class="du"><strong>{{ $inf['name'] }}</strong><strong>{{ ChatReport::took($x->speed) }}</strong></div><div class="bar"><i style="width: {{ $x->chats / $pMax * 100 }}%; background: {{ $inf['color'] }}"></i></div><div class="du kelabu"><span>{{ trans_choice(':n chat|:n chats', $x->chats, ['n' => number_format($x->chats)]) }}</span><span>{{ trans_choice(':n order|:n orders', $x->orders, ['n' => number_format($x->orders)]) }}</span></div></div></div>
            @endforeach</div></section>
    <section class="kd"><h2>{{ __('Latest orders after a chat') }}</h2>
        <div class="baris">@forelse ($orders as $x)
            <a class="pr" href="{{ route('orders.show', $x->id) }}"><x-tanda :c="config('orderia.channels.'.$x->channel)" s="38" /><div><strong>#{{ $x->number }} {{ $x->name }}</strong><span class="kelabu">{{ __(':n answered, ordered :t', ['n' => isset($people[$x->user]) ? Str::before($people[$x->user]->name, ' ') : __('Outside Orderia'), 't' => tarikh(Illuminate\Support\Carbon::parse($x->at))]) }}</span></div><strong>{{ rm($x->rm) }}</strong></a>
            @empty<p class="kosong"><x-ico n="order" s="30" />{{ __('No orders after a chat yet.') }}</p>@endforelse</div></section>
</div>
@endif
@include('reports.tarikh')
</x-layout>
