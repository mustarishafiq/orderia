@php($all = $o->items->sum('qty'))
<x-layout :title="__('Pack #:n', ['n' => $o->number])" at="pack" :back="route('pack')">
<form class="g2" method="post" action="{{ route('pack.store', $o) }}" data-pack data-label="{{ json_encode(array_values(array_filter([(string) $o->number, "#$o->number", $o->tracking, $o->ext]))) }}">@csrf<input type="hidden" name="hand" value="0">
    <div class="gl">
        <div class="kd imb-k">
            @if ($o->note)<p class="nota-kos"><x-ico n="nota" s="18" /><span>{{ $o->note }}</span></p>@endif
            <x-imbas :label="__('Product barcode or SKU')" :hint="__('Scan each product')" name="_kod" />
            <p class="imb-t" data-kata role="status">{{ __('Scan each product as it goes into the parcel.') }}</p></div>
        <section class="kd jadual-kd">@foreach ($o->items as $i)
            <div class="prk" data-item data-kod2="{{ json_encode($i->product?->codes() ?? [$i->sku]) }}" data-nama="{{ trim($i->name.' '.$i->variant) }}" data-perlu-n="{{ $i->qty }}">
                <x-pic :p="$i->product" :name="$i->name" s="64" />
                <div class="pk-n"><strong>{{ $i->name }}</strong><span class="kelabu">{{ $i->variant ? $i->variant.', ' : '' }}{{ $i->product?->barcode ?? $i->product?->sku ?? $i->sku }}</span>@if ($i->product?->shelf)<span class="st">{{ __('Shelf :s', ['s' => $i->product->shelf]) }}</span>@endif</div>
                <div class="pk-k" aria-live="polite"><b data-kira>0</b><span>/ {{ number_format($i->qty) }}</span><x-ico n="ok" w="3" /></div>
                <div class="pk-b"><input type="hidden" name="n[{{ $i->id }}]" value="0"><button type="button" class="bt" data-pk="-1" aria-label="{{ __('Less :p', ['p' => $i->name]) }}"><x-ico n="tolak" /></button><button type="button" class="bt" data-pk="1" aria-label="{{ __('More :p', ['p' => $i->name]) }}"><x-ico n="tambah" /></button>@if ($i->qty > 2)<button type="button" class="bt" data-pk="{{ $i->qty }}"><x-ico n="ok" />{{ __('All') }}</button>@endif</div>
            </div>
        @endforeach</section>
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
