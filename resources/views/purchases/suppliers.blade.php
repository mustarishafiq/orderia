<x-layout :title="__('Suppliers')" at="purchases" :back="route('purchases')">
<section class="kd jadual-kd">
    <form class="cari-baris" role="search"><label class="cari"><x-ico n="cari" /><span class="sr">{{ __('Search suppliers') }}</span><input type="search" name="search" value="{{ $search }}" placeholder="{{ __('Name or phone') }}"></label><button type="button" class="bt h rk" data-buka="p-baru"><x-ico n="tambah" /><span>{{ __('Add supplier') }}</span></button></form>
    @if ($list->isNotEmpty())<div class="tb tb-s th" aria-hidden="true"><span>{{ __('Supplier') }}</span><span>{{ __('Delivery time') }}</span><span>{{ __('On the way') }}</span><span>{{ __('Not paid yet') }}</span><span></span></div>@endif
    @forelse ($list as $s)
    <div class="tb tb-s"><div class="nm"><x-muka :u="$s" s="44" /><div><strong>{{ $s->name }}@unless ($s->active) <span class="st">{{ __('Not used') }}</span>@endunless</strong><span class="kelabu">{{ collect([$s->contact, $s->phone ? nomborTelefon($s->phone) : null])->filter()->implode(', ') ?: '-' }}</span></div></div>
        <div class="s1"><small>{{ __('Delivery time') }}</small>{{ trans_choice(':n day|:n days', $s->lead_days, ['n' => $s->lead_days]) }}</div>
        <div class="s2"><small>{{ __('On the way') }}</small>@if ($s->coming)<a class="ln" href="{{ route('purchases', ['tab' => 'coming', 'search' => $s->name]) }}">{{ trans_choice(':n purchase|:n purchases', $s->coming, ['n' => $s->coming]) }}</a>@else<span class="kelabu">-</span>@endif</div>
        <div class="s3"><small>{{ __('Not paid yet') }}</small><strong>{{ $s->unpaid ? rm((int) $s->unpaid) : '-' }}</strong></div>
        <div class="ak">@if ($s->active)<a class="bt l" href="{{ route('purchases.create', ['supplier' => $s->id]) }}" aria-label="{{ __('New purchase from :p', ['p' => $s->name]) }}"><x-ico n="troli" /><span>{{ __('Buy') }}</span></a>@endif<button type="button" class="bt" data-buka="p-{{ $s->id }}" aria-label="{{ __('Edit :n', ['n' => $s->name]) }}"><x-ico n="ubah" /><span>{{ __('Edit') }}</span></button></div></div>
    @empty<div class="kosong besar"><x-ico :n="$search ? 'cari' : 'orang'" s="40" /><strong>{{ $search ? __('No suppliers match.') : __('No suppliers yet.') }}</strong>@unless ($search)<p>{{ __('Add who you buy from, so purchases and low stock go to the right place.') }}</p><button type="button" class="bt h" data-buka="p-baru"><x-ico n="tambah" />{{ __('Add supplier') }}</button>@endunless</div>@endforelse
    {{ $list->links('pager') }}
</section>
<x-panel id="p-baru" :title="__('Add supplier')" wide><form method="post" action="{{ route('suppliers.store') }}">@csrf<x-supplier-form /><div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="silang" />{{ __('Close') }}</button><button class="bt h"><x-ico n="ok" />{{ __('Save') }}</button></div></form></x-panel>
@foreach ($list as $s)
<x-panel id="p-{{ $s->id }}" :title="__('Edit supplier')" wide><form method="post" action="{{ route('suppliers.update', $s) }}">@csrf @method('put')<x-supplier-form :s="$s" /><div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="silang" />{{ __('Close') }}</button><button class="bt h"><x-ico n="ok" />{{ __('Save') }}</button></div></form></x-panel>
@endforeach
</x-layout>
