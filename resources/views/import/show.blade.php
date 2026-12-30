@php
    $k = $i->kind; $order = in_array($k, ['orders', 'past']);
    $boleh = $n['new'] + $n['change'];
    $padan = count($i->map);
    $jubin = array_filter(['new' => [['orders' => __('New orders'), 'products' => __('New products'), 'customers' => __('New customers'), 'past' => __('Old orders')][$k], 'tambah', 'jb-a'], 'change' => $order ? null : [__('Updated'), 'ubah', 'jb-c'], 'same' => [$order ? __('Skipped') : __('No change'), 'ok', 'jb-f'], 'bad' => [__('Problems'), 'amaran', 'jb-e']]);
    $keadaan = ['new' => [__('New'), 'b-ok'], 'change' => [__('Update'), 'b-set'], 'same' => [$order ? __('Already in') : __('No change'), ''], 'bad' => [__('Problem'), 's-out']];
@endphp
<x-layout :title="['orders' => __('Import orders'), 'products' => __('Import products'), 'customers' => __('Import customers'), 'past' => __('Import old orders')][$k]" :at="$k === 'past' ? 'customers' : $k" :back="route('import', ['kind' => $i->kind])">
@if ($i->status === 'running')<div class="nota-kos"><x-ico n="jam" s="18" /><span>{{ __('This file is being imported now. Refresh the page in a minute.') }}</span></div>@endif
<div class="gm semak-x">
    <div class="gl">
        @if ($miss)
        <section class="kd"><h2>{{ __('Match the columns') }}</h2><p class="nota-kos"><x-ico n="amaran" s="18" /><span>{{ __('Orderia could not find: :c. Choose the right columns.', ['c' => implode(', ', $miss)]) }}</span></p>@include('import.lajur')</section>
        @else
        <nav class="jubin j{{ count($jubin) }}" aria-label="{{ __('Show') }}">@foreach ($jubin as $j => [$t, $ic, $w])<a class="{{ $w }}" @if ($n[$j]) href="{{ route('import.show', [$i, 'see' => $see === $j ? 'all' : $j]) }}" @endif @if ($see === $j) aria-current="true" @endif><span><x-ico :n="$ic" s="18" />{{ $t }}</span><b>{{ number_format($n[$j]) }}</b></a>@endforeach</nav>
        <section class="kd jadual-kd"><div class="kh"><h2>{{ $see === 'bad' ? __('Fix these in Excel') : __('What will be saved') }}</h2>@if ($see !== 'all')<a class="bt" href="{{ route('import.show', [$i, 'see' => 'all']) }}"><x-ico n="senarai" />{{ __('Show all') }}</a>@endif</div>
            @if ($see === 'bad' && $boleh)<p class="petua-x">{{ __('The good rows can go in now. The rows below stay out, and you can download them after the import.') }}</p>@endif
            @foreach ($rows as $x)
            <div @class(['tb', 'xb', 'xb2' => $see === 'bad'])><span class="xb-n"><small>{{ __('Row') }}</small>{{ $x['at'][0] }}{{ count($x['at']) > 1 ? '+'.(count($x['at']) - 1) : '' }}</span>
                <div class="xb-t"><strong>{{ $x['title'] }}</strong><span class="kelabu">{{ implode(', ', array_filter([$x['sub'], ($x['ref'] ?? '') !== '' ? __('ref :r', ['r' => $x['ref']]) : ''])) }}</span>
                    @if ($x['why'])<ul class="xb-s">@foreach (array_slice($x['why'], 0, 4) as $w)<li>{{ $w }}</li>@endforeach @if (count($x['why']) > 4)<li>{{ __('and :n more', ['n' => count($x['why']) - 4]) }}</li>@endif</ul>
                    @elseif ($order)<span class="xb-i">{{ implode(', ', array_slice($x['what'], 0, 4)) }}{{ count($x['what']) > 4 ? ' '.__('and :n more', ['n' => count($x['what']) - 4]) : '' }}</span>
                    @elseif ($x['moves'])<span class="xb-u">@foreach ($x['moves'] as [$f, $a, $b])<span>{{ $f }} <s>{{ $a }}</s> <b>{{ $b }}</b></span>@endforeach</span>
                    @elseif ($k === 'customers')@if ($x['info'])<span class="xb-i">{{ $x['info'] }}</span>@endif
                    @elseif ($x['stock'])<span class="xb-i">{{ __('Opening stock') }}: {{ number_format($x['stock']) }}</span>@endif</div>
                @if ($see !== 'bad')<strong class="xb-r">{{ $x['state'] !== 'bad' && $x['rm'] !== null ? rm($x['rm']) : '' }}</strong>
                <span class="st {{ $k === 'past' && $x['state'] === 'new' ? 'o-'.$x['stage'] : $keadaan[$x['state']][1] }}">{{ $k === 'past' && $x['state'] === 'new' ? ($x['stage'] === 'done' ? __('Completed') : \App\Models\Order::statusNames()[$x['stage']]) : $keadaan[$x['state']][0] }}@if ($x['number'] ?? null) #{{ $x['number'] }}@endif</span>@endif</div>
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
            @if ($k === 'customers')
            <label class="suis"><input type="checkbox" name="opts[replace]" value="1" data-hantar @checked($i->opts['replace'])><span>{{ __('Replace details I already have') }}</span></label>
            <p class="kelabu">{{ $i->opts['replace'] ? __('The file wins when a detail is different. Empty cells are left as they are.') : __('Customers you already have only get the details they are missing.') }}</p>
            @elseif ($k === 'past')
            @unless (isset($i->map['channel']))<label class="md">{{ __('Channel') }}<select name="opts[channel]" data-hantar><option value="">{{ __('Not sure') }}</option>@foreach (config('orderia.channels') as $c => $x)<option value="{{ $c }}" @selected($i->opts['channel'] === $c)>{{ $x['name'] }}</option>@endforeach</select></label>@endunless
            @if ($dua)<label class="md">{{ __('Dates in the file') }}<select name="opts[date]" data-hantar><option value="dmy">{{ __('Day first, 31/12/2026') }}</option><option value="mdy" @selected($i->opts['date'] === 'mdy')>{{ __('Month first, 12/31/2026') }}</option></select></label>@else<input type="hidden" name="opts[date]" value="{{ $i->opts['date'] }}">@endif
            @elseif ($order)
            <h3>{{ __('If the file does not say') }}</h3>
            <label class="md">{{ __('Channel') }}<select name="opts[channel]" data-hantar>@foreach ($channels as $j => $c)<option value="{{ $j }}" @selected($i->opts['channel'] === $j)>{{ $c['name'] }}</option>@endforeach</select></label>
            <label class="md">{{ __('Courier') }}<select name="opts[courier]" data-hantar>@if ($auto)<option value="auto" @selected($i->opts['courier'] === 'auto')>{{ __('Orderia chooses') }}</option>@endif @foreach ($couriers as $j => $c)<option value="{{ $j }}" @selected($i->opts['courier'] === $j)>{{ __($c['name']) }}</option>@endforeach</select></label>
            <label class="md">{{ __('Payment') }}<select name="opts[pay]" data-hantar>@foreach (\Illuminate\Support\Arr::except(\App\Models\Order::payNames(), 'online') as $j => $t)<option value="{{ $j }}" @selected($i->opts['pay'] === $j)>{{ $t }}</option>@endforeach</select></label>
            <x-penjual :all="$sellers" :now="$i->opts['seller'] ?? null" name="opts[seller]" data-hantar />
            <label class="suis"><input type="checkbox" name="opts[notify]" value="1" data-hantar @checked($i->opts['notify'])><span>{{ __('Message the buyers') }}</span></label>
            @if ($n['same'] || $i->opts['again'])<label class="suis"><input type="checkbox" name="opts[again]" value="1" data-hantar @checked($i->opts['again'])><span>{{ __('Import the skipped orders again') }}</span></label>@endif
            @else
            @if (isset($i->map['stock']) || isset($i->map['shelf']))<x-gudang :all="$gudang" :now="$i->opts['warehouse'] ?? $gudang->first()?->id" name="opts[warehouse]" :label="__('Stock and shelf are for')" data-hantar />@endif
            @if (isset($i->map['stock']))<label class="suis"><input type="checkbox" name="opts[stock]" value="1" data-hantar @checked($i->opts['stock'])><span>{{ __('Also correct the stock of products I already have') }}</span></label>@endif
            <p class="kelabu">{{ __('Empty cells are left as they are.') }}</p>
            @endif
        </form>
        @if ($k === 'past')<div class="jumlah"><div class="du"><span>{{ __('New customers') }}</span><strong>{{ number_format($orang['new']) }}</strong></div>@if ($orang['none'])<div class="du"><span>{{ __('Orders without a phone number') }}</span><strong>{{ number_format($orang['none']) }}</strong></div>@endif<div class="du besar"><strong>{{ __('Total') }}</strong><strong>{{ rm($rm) }}</strong></div></div><p class="kelabu">{{ __('Your stock, COD money and reports stay the same.') }}</p>
        @elseif ($order)<div class="jumlah"><div class="du"><span>{{ __('Orders to save') }}</span><strong>{{ number_format($n['new']) }}</strong></div><div class="du besar"><strong>{{ __('Total') }}</strong><strong>{{ rm($rm) }}</strong></div></div><p class="kelabu">{{ __('Prices come from Products, not from the file.') }}</p>@endif
        @if ($over)<p class="nota-kos"><x-ico n="amaran" s="18" /><span>{{ __('One import can save up to :n. Split the file first.', ['n' => number_format($over)]) }}</span></p>@endif
        <form method="post" action="{{ route('import.run', $i) }}" data-jalan-x>@csrf<button class="bt h besar" data-sibuk="{{ __('Importing, keep this page open') }}" @disabled(! $boleh || $over || $i->status === 'running')><x-ico n="ok" /><span>{{ $boleh ? match ($k) {
            'products' => trans_choice('Import :n product|Import :n products', $boleh, ['n' => number_format($boleh)]),
            'customers' => trans_choice('Import :n customer|Import :n customers', $boleh, ['n' => number_format($boleh)]),
            default => trans_choice('Import :n order|Import :n orders', $boleh, ['n' => number_format($boleh)]),
        } : __('Nothing to import') }}</span></button></form>
        @endunless
    </section>
</div>
@unless ($miss)<x-panel id="p-lajur" :title="__('Match the columns')" wide>@include('import.lajur', ['panel' => true])</x-panel>@endunless
</x-layout>
