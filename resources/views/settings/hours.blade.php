@php
    use App\Support\Away;
    use App\Support\Hours;
    $teks = $away['text'] ?? Away::usual($lang);
    $buka = ($n = $h->next()) ? Hours::when($n, $lang) : __('tomorrow at :t', ['t' => '09:00'], $lang);
    $tarikh = fn ($x) => $x['from'] === $x['to'] ? tarikh(today()->parse($x['from'])) : __(':a to :b', ['a' => tarikh(today()->parse($x['from'])), 'b' => tarikh(today()->parse($x['to']))]);
    $saluran = [['wa', 'wa', 'WhatsApp', $wa, __('Not connected yet')], ['market', 'kedai', __('Marketplaces'), $market, __('Not connected yet')]];
@endphp
<x-layout :title="__('Opening hours')" at="settings" :back="route('settings')">
<div class="g2 sama">
<div class="gl">
<section class="kd au">
    <div class="au-a"><i @class(['ikon-b', 'elok' => $h->on])><x-ico n="jam" s="22" /></i><div><h2>{{ __('When you answer buyers') }}</h2><p class="kelabu">{{ $h->on ? $h->now() : __('Off, so nights and days off count as waiting time.') }}</p></div>
        <form method="post" action="{{ route('hours') }}" class="suis">@csrf @method('put')<input type="hidden" name="flip" value="1"><input type="checkbox" name="on" value="1" data-hantar @checked($h->on) aria-label="{{ __('Use opening hours') }}"></form></div>
    <form method="post" action="{{ route('hours') }}" id="b-waktu" data-waktu data-esok="{{ __('next day') }}" data-penuh="{{ __('24 hours') }}">@csrf @method('put')
        <ul class="wk">@foreach ($h->days as $n => $d)
            @php($buka1 = old("days.$n.a", $d[0] ?? '09:00'))
            @php($tutup1 = old("days.$n.b", $d[1] ?? '18:00'))
            @php($nama = Hours::name($n))
            <li><label class="suis"><input type="checkbox" name="days[{{ $n }}][on]" value="1" @checked(old('days') ? old("days.$n.on") : $d)><span>{{ $nama }}</span></label>
                <span class="wk-j"><small>{{ $tutup1 === $buka1 ? __('24 hours') : ($tutup1 < $buka1 ? __('next day') : '') }}</small><input type="time" name="days[{{ $n }}][a]" value="{{ $buka1 }}" aria-label="{{ __(':d opens', ['d' => $nama]) }}"><span>{{ __('to') }}</span><input type="time" name="days[{{ $n }}][b]" value="{{ $tutup1 }}" aria-label="{{ __(':d closes', ['d' => $nama]) }}"></span>
                <span class="wk-x">{{ __('Closed all day') }}</span></li>@endforeach</ul>
        <div class="au-b wk-b"><button type="button" class="bt" data-samakan><x-ico n="salin" />{{ __('Same every day') }}</button><button class="bt h"><x-ico n="ok" />{{ __('Save') }}</button></div></form>
</section>
<section class="kd"><div class="kh"><h2>{{ __('Closed days') }}</h2><button type="button" class="bt l" data-buka="p-cuti"><x-ico n="tambah" />{{ __('Add') }}</button></div>
    @if ($next->isEmpty() && $past->isEmpty())<div class="kosong"><x-ico n="kalendar" s="34" /><p>{{ __('Public holidays, stock take or a family day. Add them before they come.') }}</p></div>@endif
    <div class="baris">@foreach ($next as $x)<div class="pr"><i class="ikon-g w-kl"><x-ico n="kalendar" s="21" /></i><div><strong>{{ $x['name'] ?? __('Closed') }}</strong><span class="kelabu">{{ $tarikh($x) }}</span></div>@if ($x['from'] <= today()->toDateString())<span class="st o-new">{{ __('Now') }}</span>@endif<form method="post" action="{{ route('hours.off') }}">@csrf @method('delete')<input type="hidden" name="i" value="{{ $x['i'] }}"><input type="hidden" name="from" value="{{ $x['from'] }}"><button class="bt" aria-label="{{ __('Remove :n', ['n' => $x['name'] ?? $tarikh($x)]) }}"><x-ico n="silang" /></button></form></div>@endforeach</div>
    @if ($kedai && $next->isNotEmpty())<p class="kelabu wk-k">{{ __('Buyers see the dates in your online shop, not the reason.') }}</p>@endif
    @if ($past->isNotEmpty())<details class="wk-l"><summary>{{ trans_choice(':n past closed day|:n past closed days', $past->count(), ['n' => $past->count()]) }}</summary><ul>@foreach ($past as $x)<li><span>{{ $x['name'] ?? __('Closed') }}</span><span class="kelabu">{{ $tarikh($x) }}</span></li>@endforeach</ul></details>@endif
</section>
</div>
<div class="gl">
<section class="kd au">
    <div class="au-a"><i @class(['ikon-b', 'elok' => $h->on && ($away['wa'] || $away['market'])])><x-ico n="chat" s="22" /></i><div><h2>{{ __('Answer when closed') }}</h2><p class="kelabu">{{ __('Sent once each time you are closed. The buyer stays in your list until someone answers.') }}</p></div></div>
    <form method="post" action="{{ route('hours.away') }}" data-tutup-teks data-kedai="{{ $team->name }}" data-pembeli="Aina" data-bila="{{ $buka }}">@csrf @method('put')
        <div class="wk-s">@foreach ($saluran as [$k, $i, $t, $ada, $x])<label class="suis"><i class="ikon-g {{ $k === 'wa' ? 'w-hi' : 'w-kl' }}"><x-ico :n="$i" s="21" /></i><span><strong>{{ $t }}</strong>@if (! $ada)<small>{{ $x }}</small>@elseif ($k === 'market')<small>{{ __('Skipped if the marketplace has answered by itself') }}</small>@endif</span><input type="checkbox" name="{{ $k }}" value="1" @checked($away[$k])></label>@endforeach</div>
        <label class="md">{{ __('Message') }}<textarea name="text" rows="4" maxlength="500">{{ old('text', $teks) }}</textarea></label>
        <p class="kelabu wk-k">{{ __('{open}, {shop} and {name} are filled in for each buyer.') }}</p>
        <div class="wk-p" aria-live="polite"><small>{{ __('What the buyer sees') }}</small><p data-contoh>{{ preg_replace_callback(Away::FILL, fn ($m) => ['name' => 'Aina', 'nama' => 'Aina', 'shop' => $team->name, 'kedai' => $team->name][strtolower($m[1])] ?? $buka, $teks) }}</p></div>
        @if (! $h->on)<p class="nota-kos"><x-ico n="maklumat" s="18" /><span>{{ __('This starts once your opening hours are on.') }}</span></p>
        @elseif ($wa && $h->longGap())<p class="nota-kos"><x-ico n="amaran" s="18" /><span>{{ __('You are closed for more than a day at a time. WhatsApp only allows free answers within 24 hours, so some buyers must be asked to reply first.') }}</span></p>@endif
        <div class="au-b"><span></span><button class="bt h"><x-ico n="ok" />{{ __('Save') }}</button></div></form>
</section>
</div></div>
<x-panel id="p-cuti" :title="__('Add closed days')"><form method="post" action="{{ route('hours.off') }}">@csrf
    <label class="md"><span>{{ __('Reason') }} <small>{{ __('(optional)') }}</small></span><input name="name" maxlength="60" placeholder="{{ __('Example: Hari Raya') }}" value="{{ old('name') }}"></label>
    <div class="medan2"><label class="md">{{ __('First day') }}<input type="date" name="from" required value="{{ old('from') }}"></label><label class="md"><span>{{ __('Last day') }} <small>{{ __('(optional)') }}</small></span><input type="date" name="to" value="{{ old('to') }}"></label></div>
    <div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="silang" />{{ __('Close') }}</button><button class="bt h"><x-ico n="ok" />{{ __('Save') }}</button></div></form></x-panel>
</x-layout>
