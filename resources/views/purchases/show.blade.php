@php
    [$nama, $warna] = $p->stage();
    $s = $p->supplier;
    $baki = $p->items->filter(fn ($i) => $i->left());
    $tiada = $p->subtotal + $p->shipping - $p->total;
    $langkah = [['nota', __('Created'), $p->created_at], ['hantar', __('Ordered'), $p->ordered_at], ['kotak', __('Goods received'), $p->status === 'done' ? $p->closed_at : null]];
    $senarai = $p->items->map(fn ($i) => "- $i->qty x ".trim($i->product->name.' '.$i->product->variant).' ('.$i->product->sku.')')->implode("\n");
    $mesej = __('Hi :name, we would like to order (:n):', ['name' => $s?->contact ?: $s?->name, 'n' => $p->code()])."\n".$senarai.($p->note ? "\n\n".$p->note : '')."\n\n".auth()->user()->team->name;
@endphp
<x-layout :title="$p->code()" at="purchases" :back="route('purchases', ['tab' => $p->isComing() ? 'coming' : ($p->status === 'cancelled' ? 'all' : $p->status)])">
<section class="kd">
    @if ($p->status === 'cancelled')<div class="batal"><x-ico n="silang" /><strong>{{ __('Cancelled') }}</strong><span class="kelabu">{{ $p->closed_at ? bila($p->closed_at) : '' }}</span></div>
    @else<ol class="langkah n3">@foreach ($langkah as $k => [$i, $n, $t])<li @class(['dah' => $t, 'kini' => $t && ! ($langkah[$k + 1][2] ?? null)])><i><x-ico :n="$i" /></i><strong>{{ $n }}</strong><small>{{ $t ? bila($t) : ($k === 2 && $p->isComing() ? ($p->status === 'partial' ? __('Partly arrived') : ($p->expect_on ? __('Expected :d', ['d' => tarikh($p->expect_on)]) : '')) : '') }}</small></li>@endforeach</ol>@endif
    @if ($admin)<div class="tindak rata">
        @if ($p->status === 'draft')<form method="post" action="{{ route('purchases.order', $p) }}">@csrf<button class="bt h"><x-ico n="hantar" />{{ __('Mark as ordered') }}</button></form>@endif
        @if ($s?->phone && $p->status !== 'cancelled')<a class="bt" href="https://wa.me/{{ $s->phone }}?text={{ rawurlencode($mesej) }}" target="_blank" rel="noopener"><x-ico n="wa" />WhatsApp</a>@endif
        <a class="bt" href="{{ route('purchases.print', $p) }}" target="_blank"><x-ico n="cetak" />{{ __('Print') }}</a>
        @if ($p->canEdit())<a class="bt" href="{{ route('purchases.edit', $p) }}"><x-ico n="ubah" />{{ __('Edit') }}</a>@endif
        @if (in_array($p->status, ['draft', 'ordered']))<button class="bt x" data-buka="p-batal"><x-ico n="silang" />{{ __('Cancel purchase') }}</button>@endif
        @if ($p->status === 'partial')<button class="bt" data-buka="p-tutup"><x-ico n="ok" />{{ __('Close purchase') }}</button>@endif
    </div>@endif
</section>
<div class="g2">
    <div class="gl">
        @if ($p->isComing())
        <form class="kd" id="terima" method="post" action="{{ route('purchases.receive', $p) }}" data-semak>@csrf<input type="hidden" name="token" value="{{ old('token', Str::random(32)) }}">
            <h2>{{ __('Receive goods') }}</h2><p class="kelabu">{{ __('Count what arrived. Good units go on the shelf. Damaged units stay on the way until they are replaced.') }}</p>
            <div class="baris">@foreach ($baki as $i)
                <div class="semak" data-jangka="{{ $i->left() }}"><div class="nm"><x-pic :p="$i->product" /><div><strong>{{ $i->product->name }}</strong><span class="kelabu">{{ $i->product->variant ? $i->product->variant.', ' : '' }}{{ trans_choice(':n unit expected|:n units expected', $i->left(), ['n' => number_format($i->left())]) }}</span><span class="st s-low" data-kurang-n="{{ __(':n still to come', ['n' => ':n']) }}" hidden></span></div></div>
                @foreach (['good' => [__('Good'), $i->left()], 'damaged' => [__('Damaged'), 0]] as $k => [$n, $v])
                <div class="kira k-{{ $k }}"><span>{{ $n }}</span><div class="bil"><button type="button" class="bt" data-langkah="-1" aria-label="{{ __('Less :p', ['p' => $n]) }}"><x-ico n="tolak" /></button><input type="number" name="{{ $k }}[{{ $i->id }}]" min="0" max="{{ $i->left() }}" inputmode="numeric" value="{{ old($k)[$i->id] ?? $v }}" aria-label="{{ $n }}, {{ $i->product->name }}"><button type="button" class="bt" data-langkah="1" aria-label="{{ __('More :p', ['p' => $n]) }}"><x-ico n="tambah" /></button></div></div>
                @endforeach</div>
            @endforeach</div>
            <x-gudang class="jarak-a" :all="$gudang" :now="$p->warehouse_id" :label="__('Put the goods in')" />
            <label class="md jarak-a"><span>{{ __('Note') }} <small>{{ __('(optional)') }}</small></span><input name="note" maxlength="200" placeholder="{{ __('Example: delivery order number') }}" value="{{ old('note') }}"></label>
            <button class="bt h besar"><x-ico n="ok" />{{ __('Save and add to stock') }}</button>
        </form>
        @endif
        <section class="kd"><h2>{{ __('Products') }}</h2>
            <div class="baris">@foreach ($p->items as $i)<div class="pr"><x-pic :p="$i->product" s="52" /><div><strong>{{ $i->product->name }}</strong><span class="kelabu">{{ $i->product->variant ? $i->product->variant.', ' : '' }}{{ $i->product->sku }}</span>
                @if ($i->got || $i->damaged || $p->isComing())<div class="cip-st"><span class="st {{ $i->left() ? '' : 'b-ok' }}">{{ __(':a of :b arrived', ['a' => number_format($i->got), 'b' => number_format($i->qty)]) }}</span>@if ($i->damaged)<span class="st s-out">{{ __('Damaged') }} {{ number_format($i->damaged) }}</span>@endif</div>@endif</div>
                @if ($admin)<span class="kali">{{ number_format($i->qty) }} x {{ rm($i->cost) }}</span><strong>{{ rm($i->qty * $i->cost) }}</strong>@else<strong>{{ trans_choice(':n unit|:n units', (int) $i->qty, ['n' => number_format($i->qty)]) }}</strong>@endif</div>@endforeach</div>
            @if ($admin)<div class="jumlah"><div class="du"><span>{{ __('Products') }}</span><span>{{ rm($p->subtotal) }}</span></div><div class="du"><span>{{ __('Shipping') }}</span><span>{{ rm($p->shipping) }}</span></div>@if ($tiada)<div class="du"><span>{{ __('Did not arrive') }}</span><span>{{ rm(-$tiada) }}</span></div>@endif<div class="du besar"><strong>{{ __('Total') }}</strong><strong>{{ rm($p->total) }}</strong></div></div>@endif
        </section>
    </div>
    <div class="gl">
        <section class="kd"><div class="kh"><h2>{{ __('Supplier') }}</h2><span class="st {{ $warna }}">{{ $nama }}</span></div>
            @if ($s)<div class="nm"><x-muka :u="$s" s="44" /><div><strong>{{ $s->name }}</strong>@if ($s->contact)<span class="kelabu">{{ $s->contact }}</span>@endif</div></div>@else<p class="kelabu">{{ __('No supplier yet') }}</p>@endif
            <dl class="butir jarak-a l100">@if ($s?->phone)<dt>{{ __('Phone') }}</dt><dd><a class="ln" href="tel:+{{ $s->phone }}">{{ nomborTelefon($s->phone) }}</a></dd>@endif<dt>{{ __('Expected') }}</dt><dd @class(['turun' => $p->isLate()])>{{ $p->expect_on ? tarikh($p->expect_on) : '-' }}</dd>@if ($gudang->isNotEmpty() && $p->warehouse)<dt>{{ __('Deliver to') }}</dt><dd>{{ $p->warehouse->name }}</dd>@endif<dt>{{ __('By') }}</dt><dd>{{ $p->user?->name ?? '-' }}</dd>@if ($p->note)<dt>{{ __('Note') }}</dt><dd class="catat">{{ $p->note }}</dd>@endif</dl></section>
        @if ($admin && ! in_array($p->status, ['draft', 'cancelled']))
        <section class="kd"><h2>{{ __('Payment') }}</h2>
            <div class="du besar-rm"><strong>{{ rm($p->paid ?? $p->total) }}</strong><span class="st b-{{ $p->paid_at ? 'ok' : 'low' }}">{{ $p->paid_at ? __('Paid') : __('Not paid') }}</span></div>
            @if ($p->paid_at && $p->paid !== $p->total)<p class="jarak-a"><span class="st s-low">{{ $p->paid > $p->total ? __(':rm overpaid', ['rm' => rm($p->paid - $p->total)]) : __(':rm short', ['rm' => rm($p->total - $p->paid)]) }}</span> <span class="kelabu">{{ __('The purchase total is :rm.', ['rm' => rm($p->total)]) }}</span></p>@endif
            @if ($p->paid_at)<p class="kelabu">{{ bila($p->paid_at) }}@if ($p->paid_ref), {{ $p->paid_ref }}@endif</p><form method="post" action="{{ route('purchases.unpay', $p) }}">@csrf @method('delete')<button class="bt"><x-ico n="pulang" />{{ __('Undo payment') }}</button></form>
            @else<button class="bt l besar jarak-a" data-buka="p-bayar"><x-ico n="duit" />{{ __('Record payment') }}</button>@endif</section>
        @endif
        @if ($p->receipts->isNotEmpty())
        <section class="kd"><h2>{{ __('Deliveries') }}</h2><ol class="sejarah">@foreach ($p->receipts as $x)<li><i></i><div><strong>{{ trans_choice(':n unit|:n units', (int) $x->good, ['n' => number_format($x->good)]) }}@if ($x->damaged), {{ __(':n damaged', ['n' => number_format($x->damaged)]) }}@endif</strong>@if ($x->note)<p>{{ $x->note }}</p>@endif<span class="kelabu">{{ $gudang->isNotEmpty() && $x->warehouse ? $x->warehouse->name.', ' : '' }}{{ $x->user?->name ?? '-' }}, {{ bila($x->created_at) }}</span></div></li>@endforeach</ol></section>
        @endif
    </div>
</div>
@if ($admin)
@if (in_array($p->status, ['draft', 'ordered']))<x-panel id="p-batal" :title="__('Cancel :n?', ['n' => $p->code()])"><form method="post" action="{{ route('purchases.cancel', $p) }}">@csrf<p>{{ $p->status === 'draft' ? __('This draft will not be ordered. This cannot be undone.') : __('Tell the supplier yourself. This cannot be undone.') }}</p><div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="kiri" />{{ __('Keep purchase') }}</button><button class="bt m"><x-ico n="silang" />{{ __('Cancel purchase') }}</button></div></form></x-panel>@endif
@if ($p->status === 'partial')<x-panel id="p-tutup" :title="__('Close :n?', ['n' => $p->code()])"><form method="post" action="{{ route('purchases.close', $p) }}">@csrf<p>{{ __(':n units will no longer be waited for, and the total drops to what arrived. This cannot be undone.', ['n' => number_format($baki->sum(fn ($i) => $i->left()))]) }}</p><div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="kiri" />{{ __('Keep waiting') }}</button><button class="bt h"><x-ico n="ok" />{{ __('Close purchase') }}</button></div></form></x-panel>@endif
@if (! $p->paid_at && ! in_array($p->status, ['draft', 'cancelled']))<x-panel id="p-bayar" :title="__('Record payment')"><form method="post" action="{{ route('purchases.pay', $p) }}">@csrf<p class="kelabu">{{ __('Pay the supplier yourself, then record it here.') }}</p>
    <label class="md">{{ __('Amount (RM)') }}<input name="amount" required inputmode="decimal" pattern="[0-9]+(\.[0-9]{1,2})?" value="{{ old('amount', number_format($p->total / 100, 2, '.', '')) }}"></label>
    <label class="md"><span>{{ __('Reference') }} <small>{{ __('(optional)') }}</small></span><input name="ref" maxlength="100" placeholder="{{ __('Example: transfer reference') }}" value="{{ old('ref') }}"></label>
    <div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="silang" />{{ __('Close') }}</button><button class="bt h"><x-ico n="ok" />{{ __('Save payment') }}</button></div></form></x-panel>@endif
@endif
</x-layout>
