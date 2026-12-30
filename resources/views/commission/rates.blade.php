@php(['say' => $say] = ['say' => fn ($r) => \App\Support\Commission::say($r)])
<x-layout :title="__('Commission')" at="commission">
<section class="kd jadual-kd">@include('commission.atas', ['tab' => 'rates'])
    <div class="km-u"><i class="ikon-b elok"><x-ico n="komisen" s="22" /></i><div><h2>{{ __('Usual rate') }}</h2><p class="kelabu">{{ __('For every seller without a rate of their own. Percent is taken from product sales after discount, without shipping.') }}</p></div><strong>{{ $say($usual) }}</strong><button type="button" class="bt" data-buka="p-biasa"><x-ico n="ubah" />{{ __('Edit') }}</button></div>
</section>
<div class="g2 sama">
<section class="kd jadual-kd"><div class="kh"><div><h2>{{ __('Products with a special rate') }}</h2><p class="kelabu">{{ __('This rate wins, whoever sells it.') }}</p></div>@if ($products->isNotEmpty())<button type="button" class="bt h rk" data-buka="p-khas"><x-ico n="tambah" /><span>{{ __('Add product') }}</span></button>@endif</div>
    @forelse ($special as $p)<div class="km-k"><x-pic :p="$p" s="44" /><span><strong>{{ $p->name }}</strong><small>{{ $p->variant ? $p->variant.', ' : '' }}{{ $p->sku }}</small></span><b>{{ $say($p) }}</b><form method="post" action="{{ route('commission.plain', $p) }}">@csrf @method('delete')<button class="bt x" aria-label="{{ __('Remove the special rate of :p', ['p' => trim("$p->name $p->variant")]) }}" title="{{ __('Use the usual rate') }}"><x-ico n="silang" /></button></form></div>
    @empty<div class="kosong"><x-ico n="kotak" s="34" /><strong>{{ __('No special products') }}</strong><p>{{ __('Give more for products you want to push, or less for ones with a thin margin.') }}</p></div>@endforelse
    {{ $special->links('pager') }}
</section>
<section class="kd jadual-kd"><div class="kh"><div><h2>{{ __('Sellers with their own rate') }}</h2><p class="kelabu">{{ __('Set it on the seller\'s page.') }}</p></div></div>
    @forelse ($own as $s)<a class="km-k" href="{{ route('commission.show', $s) }}"><x-muka :u="$s->face()" s="44" /><span><strong>{{ $s->name }}</strong><small>{{ $s->kindName() }}</small></span><b>{{ $say($s) }}</b><x-ico n="kanan" s="16" /></a>
    @empty<div class="kosong"><x-ico n="orang" s="34" /><strong>{{ __('Everyone uses the usual rate') }}</strong></div>@endforelse
</section>
</div>
<x-panel id="p-biasa" :title="__('Usual rate')"><form method="post" action="{{ route('commission.usual') }}">@csrf @method('put')<x-kadar :r="$usual" /><p class="kelabu petua">{{ __('A new rate is used for new orders only.') }}</p>
    <div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="silang" />{{ __('Close') }}</button><button class="bt h"><x-ico n="ok" />{{ __('Save') }}</button></div></form></x-panel>
<x-panel id="p-khas" :title="__('Special rate for a product')"><form method="post" action="{{ route('commission.special') }}">@csrf<label class="md">{{ __('Product') }}<select name="product" required><option value="">{{ __('Choose a product') }}</option>@foreach ($products as $p)<option value="{{ $p->id }}">{{ trim("$p->name $p->variant") }} ({{ $p->sku }})</option>@endforeach</select></label><x-kadar /><p class="kelabu petua">{{ __('A new rate is used for new orders only.') }}</p>
    <div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="silang" />{{ __('Close') }}</button><button class="bt h"><x-ico n="ok" />{{ __('Save') }}</button></div></form></x-panel>
</x-layout>
