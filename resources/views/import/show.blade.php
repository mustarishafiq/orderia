@php
    $order = $i->kind === 'orders';
    $boleh = $n['new'] + $n['change'];
    $padan = count($i->map);
    $jubin = array_filter(['new' => [$order ? __('New orders') : __('New products'), 'tambah', 'jb-a'], 'change' => $order ? null : [__('Updated'), 'ubah', 'jb-c'], 'same' => [$order ? __('Skipped') : __('No change'), 'ok', 'jb-f'], 'bad' => [__('Problems'), 'amaran', 'jb-e']]);
    $keadaan = ['new' => [__('New'), 'b-ok'], 'change' => [__('Update'), 'b-set'], 'same' => [$order ? __('Already in') : __('No change'), ''], 'bad' => [__('Problem'), 's-out']];
@endphp
<x-layout :title="$order ? __('Import orders') : __('Import products')" :at="$i->kind" :back="route('import', ['kind' => $i->kind])">
@if ($i->status === 'running')<div class="nota-kos"><x-ico n="jam" s="18" /><span>{{ __('This file is being imported now. Refresh the page in a minute.') }}</span></div>@endif
<div class="gm semak-x">
    <div class="gl">
        @if ($miss)
        <section class="kd"><h2>{{ __('Match the columns') }}</h2><p class="nota-kos"><x-ico n="amaran" s="18" /><span>{{ __('Orderia could not find: :c. Choose the right columns.', ['c' => implode(', ', $miss)]) }}</span></p>@include('import.lajur')</section>
        @else
        <nav class="jubin j{{ count($jubin) }}" aria-label="{{ __('Show') }}">@foreach ($jubin as $k => [$t, $ic, $w])<a class="{{ $w }}" @if ($n[$k]) href="{{ route('import.show', [$i, 'see' => $see === $k ? 'all' : $k]) }}" @endif @if ($see === $k) aria-current="true" @endif><span><x-ico :n="$ic" s="18" />{{ $t }}</span><b>{{ number_format($n[$k]) }}</b></a>@endforeach</nav>
        <section class="kd jadual-kd"><div class="kh"><h2>{{ $see === 'bad' ? __('Fix these in Excel') : __('What will be saved') }}</h2>@if ($see !== 'all')<a class="bt" href="{{ route('import.show', [$i, 'see' => 'all']) }}"><x-ico n="senarai" />{{ __('Show all') }}</a>@endif</div>
            @if ($see === 'bad' && $boleh)<p class="petua-x">{{ __('The good rows can go in now. The rows below stay out, and you can download them after the import.') }}</p>@endif
            @foreach ($rows as $x)
            <div @class(['tb', 'xb', 'xb2' => $see === 'bad'])><span class="xb-n"><small>{{ __('Row') }}</small>{{ $x['at'][0] }}{{ count($x['at']) > 1 ? '+'.(count($x['at']) - 1) : '' }}</span>
                <div class="xb-t"><strong>{{ $x['title'] }}</strong><span class="kelabu">{{ implode(', ', array_filter([$x['sub'], ($x['ref'] ?? '') !== '' ? __('ref :r', ['r' => $x['ref']]) : ''])) }}</span>
                    @if ($x['why'])<ul class="xb-s">@foreach (array_slice($x['why'], 0, 4) as $w)<li>{{ $w }}</li>@endforeach @if (count($x['why']) > 4)<li>{{ __('and :n more', ['n' => count($x['why']) - 4]) }}</li>@endif</ul>
                    @elseif ($order)<span class="xb-i">{{ implode(', ', array_slice($x['what'], 0, 4)) }}{{ count($x['what']) > 4 ? ' '.__('and :n more', ['n' => count($x['what']) - 4]) : '' }}</span>
                    @elseif ($x['moves'])<span class="xb-u">@foreach ($x['moves'] as [$f, $a, $b])<span>{{ $f }} <s>{{ $a }}</s> <b>{{ $b }}</b></span>@endforeach</span>
                    @elseif ($x['stock'])<span class="xb-i">{{ __('Opening stock') }}: {{ number_format($x['stock']) }}</span>@endif</div>
                @if ($see !== 'bad')<strong class="xb-r">{{ $x['state'] !== 'bad' ? rm($x['rm']) : '' }}</strong>
                <span class="st {{ $keadaan[$x['state']][1] }}">{{ $keadaan[$x['state']][0] }}@if ($x['number'] ?? null) #{{ $x['number'] }}@endif</span>@endif</div>
            @endforeach
            {{ $rows->links('pager') }}
        </section>
        @endif
    </div>
    <section class="kd ringkas">
        <div class="nk fail-x"><i><x-ico n="nota" s="22" /></i><div><strong>{{ $i->name }}</strong><span class="kelabu">{{ trans_choice(':n row|:n rows', $i->total, ['n' => number_format($i->total)]) }}</span></div><form method="post" action="{{ route('import.destroy', $i) }}">@csrf @method('delete')<button class="bt x" aria-label="{{ __('Remove this file') }}" title="{{ __('Remove this file') }}"><x-ico n="silang" /></button></form></div>
        @unless ($miss)
        <button type="button" class="bt penuh-b" data-buka="p-lajur"><x-ico n="tetapan" />{{ __(':a of :b columns matched', ['a' => $padan, 'b' => count($sheet['head'])]) }}</button>
        <form method="post" action="{{ route('import.update', $i) }}" class="borang2 pil-x">@csrf @method('put')<input type="hidden" name="opts[x]" value="1">
            @if ($order)
            <h3>{{ __('If the file does not say') }}</h3>
            <label class="md">{{ __('Channel') }}<select name="opts[channel]" data-hantar>@foreach ($channels as $k => $c)<option value="{{ $k }}" @selected($i->opts['channel'] === $k)>{{ $c['name'] }}</option>@endforeach</select></label>
            <label class="md">{{ __('Courier') }}<select name="opts[courier]" data-hantar>@if ($auto)<option value="auto" @selected($i->opts['courier'] === 'auto')>{{ __('Orderia chooses') }}</option>@endif @foreach ($couriers as $k => $c)<option value="{{ $k }}" @selected($i->opts['courier'] === $k)>{{ __($c['name']) }}</option>@endforeach</select></label>
            <label class="md">{{ __('Payment') }}<select name="opts[pay]" data-hantar>@foreach (\Illuminate\Support\Arr::except(\App\Models\Order::payNames(), 'online') as $k => $t)<option value="{{ $k }}" @selected($i->opts['pay'] === $k)>{{ $t }}</option>@endforeach</select></label>
            <x-penjual :all="$sellers" :now="$i->opts['seller'] ?? null" name="opts[seller]" data-hantar />
            <label class="suis"><input type="checkbox" name="opts[notify]" value="1" data-hantar @checked($i->opts['notify'])><span>{{ __('Message the buyers') }}</span></label>
            @if ($n['same'] || $i->opts['again'])<label class="suis"><input type="checkbox" name="opts[again]" value="1" data-hantar @checked($i->opts['again'])><span>{{ __('Import the skipped orders again') }}</span></label>@endif
            @else
            @if (isset($i->map['stock']) || isset($i->map['shelf']))<x-gudang :all="$gudang" :now="$i->opts['warehouse'] ?? $gudang->first()?->id" name="opts[warehouse]" :label="__('Stock and shelf are for')" data-hantar />@endif
            @if (isset($i->map['stock']))<label class="suis"><input type="checkbox" name="opts[stock]" value="1" data-hantar @checked($i->opts['stock'])><span>{{ __('Also correct the stock of products I already have') }}</span></label>@endif
            <p class="kelabu">{{ __('Empty cells are left as they are.') }}</p>
            @endif
        </form>
        @if ($order)<div class="jumlah"><div class="du"><span>{{ __('Orders to save') }}</span><strong>{{ number_format($n['new']) }}</strong></div><div class="du besar"><strong>{{ __('Total') }}</strong><strong>{{ rm($rm) }}</strong></div></div><p class="kelabu">{{ __('Prices come from Products, not from the file.') }}</p>@endif
        @if ($over)<p class="nota-kos"><x-ico n="amaran" s="18" /><span>{{ __('One import can save up to :n. Split the file first.', ['n' => number_format($over)]) }}</span></p>@endif
        <form method="post" action="{{ route('import.run', $i) }}" data-jalan-x>@csrf<button class="bt h besar" data-sibuk="{{ __('Importing, keep this page open') }}" @disabled(! $boleh || $over || $i->status === 'running')><x-ico n="ok" /><span>{{ $boleh ? ($order ? trans_choice('Import :n order|Import :n orders', $boleh, ['n' => number_format($boleh)]) : trans_choice('Import :n product|Import :n products', $boleh, ['n' => number_format($boleh)])) : __('Nothing to import') }}</span></button></form>
        @endunless
    </section>
</div>
@unless ($miss)<x-panel id="p-lajur" :title="__('Match the columns')" wide>@include('import.lajur', ['panel' => true])</x-panel>@endunless
</x-layout>
