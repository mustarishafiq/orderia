@php([$nama, $warna] = $t->stage())
@php($terima = $t->status === 'sent' && Gate::check('stock'))
<x-layout :title="$t->code()" at="warehouses" :back="route('warehouses')">
<section class="kd">
    @if ($t->status === 'cancelled')<div class="batal"><x-ico n="silang" /><strong>{{ __('Cancelled') }}</strong><span class="kelabu">{{ bila($t->done_at) }}</span></div>
    @else<ol class="langkah n2"><li @class(['dah', 'kini' => ! $t->done_at])><i><x-ico n="lori" /></i><strong>{{ __('Left :w', ['w' => $t->from->name]) }}</strong><small>{{ bila($t->created_at) }}</small></li><li @class(['dah kini' => $t->done_at])><i><x-ico n="gudang" /></i><strong>{{ $t->done_at ? __('Arrived in :w', ['w' => $t->to->name]) : __('Going to :w', ['w' => $t->to->name]) }}</strong><small>{{ $t->done_at ? bila($t->done_at) : '' }}</small></li></ol>@endif
    @if ($terima)<div class="tindak rata"><button type="button" class="bt x" data-buka="p-batal"><x-ico n="silang" />{{ __('Cancel the move') }}</button></div>@endif
</section>
<div class="g2">
    @if ($terima)
    <form class="kd" method="post" action="{{ route('transfers.receive', $t) }}" data-semak>@csrf
        <h2>{{ __('Check in the goods') }}</h2><p class="kelabu">{{ __('Count what arrived in :w. Units that are missing are taken off the stock.', ['w' => $t->to->name]) }}</p>
        <div class="baris">@foreach ($t->items as $i)
            <div class="semak satu-k" data-jangka="{{ $i->qty }}"><div class="nm"><x-pic :p="$i->product" /><div><strong>{{ $i->product->name }}</strong><span class="kelabu">{{ $i->product->variant ? $i->product->variant.', ' : '' }}{{ trans_choice(':n unit expected|:n units expected', $i->qty, ['n' => number_format($i->qty)]) }}</span><span class="st s-low" data-kurang-n="{{ __(':n missing', ['n' => ':n']) }}" hidden></span></div></div>
            <div class="kira k-good"><span>{{ __('Arrived') }}</span><div class="bil"><button type="button" class="bt" data-langkah="-1" aria-label="{{ __('Less :p', ['p' => $i->product->name]) }}"><x-ico n="tolak" /></button><input type="number" name="good[{{ $i->id }}]" min="0" max="{{ $i->qty }}" inputmode="numeric" value="{{ old('good')[$i->id] ?? $i->qty }}" aria-label="{{ __('Arrived') }}, {{ $i->product->name }}"><button type="button" class="bt" data-langkah="1" aria-label="{{ __('More :p', ['p' => $i->product->name]) }}"><x-ico n="tambah" /></button></div></div></div>
        @endforeach</div>
        <button class="bt h besar"><x-ico n="ok" />{{ __('Check in') }}</button>
    </form>
    @else
    <section class="kd"><h2>{{ __('Products') }}</h2><div class="baris">@foreach ($t->items as $i)<div class="pr"><x-pic :p="$i->product" s="52" /><div><strong>{{ $i->product->name }}</strong><span class="kelabu">{{ $i->product->variant ? $i->product->variant.', ' : '' }}{{ $i->product->sku }}</span>@if ($i->got !== null && $i->got < $i->qty)<span class="st s-out">{{ __(':n missing', ['n' => number_format($i->qty - $i->got)]) }}</span>@endif</div><strong>{{ trans_choice(':n unit|:n units', (int) ($i->got ?? $i->qty), ['n' => number_format($i->got ?? $i->qty)]) }}</strong></div>@endforeach</div></section>
    @endif
    <section class="kd"><div class="kh"><h2>{{ __('Details') }}</h2><span class="st {{ $warna }}">{{ $nama }}</span></div>
        <dl class="butir l100"><dt>{{ __('From') }}</dt><dd>{{ $t->from->name }}</dd><dt>{{ __('To') }}</dt><dd>{{ $t->to->name }}</dd><dt>{{ __('Sent by') }}</dt><dd>{{ $t->user?->name ?? '-' }}</dd>@if ($t->status === 'done')<dt>{{ __('Checked in by') }}</dt><dd>{{ $t->receiver?->name ?? '-' }}</dd>@endif @if ($t->note)<dt>{{ __('Note') }}</dt><dd class="catat">{{ $t->note }}</dd>@endif</dl></section>
</div>
@if ($terima)<x-panel id="p-batal" :title="__('Cancel the move?')"><form method="post" action="{{ route('transfers.cancel', $t) }}">@csrf<p>{{ __('All the units go back to :w and can be sold from there again.', ['w' => $t->from->name]) }}</p><div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="kiri" />{{ __('Keep it') }}</button><button class="bt m"><x-ico n="silang" />{{ __('Cancel the move') }}</button></div></form></x-panel>@endif
</x-layout>
