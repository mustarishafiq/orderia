@php($all = $o->items->sum(fn ($i) => $i->qty * $i->parts->sum('each')))
<x-layout :title="__('Pack #:n', ['n' => $o->number])" at="pack" :back="route('pack')">
<form class="g2" method="post" action="{{ route('pack.store', $o) }}" data-pack data-label="{{ json_encode(array_values(array_filter([(string) $o->number, "#$o->number", $o->tracking, $o->ext ?? $o->store?->name]))) }}">@csrf<input type="hidden" name="hand" value="0">
    <div class="gl">
        <div class="kd imb-k">
            @if ($o->note)<p class="nota-kos"><x-ico n="nota" s="18" /><span>{{ $o->note }}</span></p>@endif
            <x-imbas :label="__('Product barcode or SKU')" :hint="__('Scan each product')" name="_kod" />
            <p class="imb-t" data-kata role="status">{{ __('Scan each product as it goes into the parcel.') }}</p></div>
        <section class="kd jadual-kd">@foreach ($o->items as $i) @foreach ($i->parts as $x)
            @php($p = $x->product) @php($n = $i->qty * $x->each) @php($set = $i->product?->bundle)
            {{-- Bundle yang dah siap dibungkus boleh diimbas guna kodnya sendiri. --}}
            <div class="prk" data-item data-kod2="{{ json_encode($p->codes()) }}" data-nama="{{ trim($p->name.' '.$p->variant) }}" data-perlu-n="{{ $n }}" @if ($set) data-set="{{ $i->id }}" data-set-n="{{ $x->each }}" data-set-kod="{{ json_encode($i->product->codes()) }}" data-set-nama="{{ trim($i->name.' '.$i->variant) }}" @endif>
                <x-pic :p="$p" s="64" />
                <div class="pk-n"><strong>{{ $p->name }}</strong><span class="kelabu">{{ $p->variant ? $p->variant.', ' : '' }}{{ $p->barcode ?? $p->sku }}</span><span class="pk-c">@if ($rak = $p->shelfAt($o->warehouse_id))<span class="st">{{ $p::shelfName($rak) }}</span>@endif @if ($set)<span class="st b-set"><x-ico n="set" s="15" /><span>{{ $i->name }}</span></span>@endif</span></div>
                <div class="pk-k" aria-live="polite"><b data-kira>0</b><span>/ {{ number_format($n) }}</span><x-ico n="ok" w="3" /></div>
                <div class="pk-b"><input type="hidden" name="n[{{ $x->id }}]" value="0"><button type="button" class="bt" data-pk="-1" aria-label="{{ __('Less :p', ['p' => $p->name]) }}"><x-ico n="tolak" /></button><button type="button" class="bt" data-pk="1" aria-label="{{ __('More :p', ['p' => $p->name]) }}"><x-ico n="tambah" /></button>@if ($n > 2)<button type="button" class="bt" data-pk="{{ $n }}"><x-ico n="ok" />{{ __('All') }}</button>@endif</div>
            </div>
        @endforeach @endforeach</section>
    </div>
    <div class="gl">
        <section class="kd pk-r"><div class="kh"><h2>{{ $o->name }}</h2><x-tanda :c="$o->channelInfo()" /></div>
            <dl class="butir l100"><dt>{{ __('Courier') }}</dt><dd>{{ __($o->courierInfo()['name']) }}</dd><dt>{{ __('Tracking') }}</dt><dd>{{ $o->tracking ?: '-' }}</dd><dt>{{ __('City') }}</dt><dd>{{ $o->place() }}</dd>@if ($o->ship_by)<dt>{{ __('Ship by') }}</dt><dd>{{ bila($o->ship_by) }}</dd>@endif</dl>
            <div class="pk-j"><div class="du"><strong>{{ __('In the parcel') }}</strong><strong><span data-jum-k>0</span> / {{ number_format($all) }}</strong></div><div class="bar"><i class="b-ok" data-bar style="width: 0"></i></div></div>
            <button class="bt h besar" data-siap disabled><x-ico n="ok" />{{ __('Packed') }}</button>
            <a class="bt besar jarak-s" href="{{ route('orders.show', $o) }}"><x-ico n="mata" />{{ __('View order') }}</a>
        </section>
    </div>
</form>
</x-layout>
