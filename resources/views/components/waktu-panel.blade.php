{{-- Waktu buka seminggu dan tarikh tutup yang dekat. Sebab tutup tak ditunjuk, sebab ia catatan kedai sendiri. --}}
@props(['h'])
@php
    use App\Support\Hours;
    $cuti = $h->closing();
    $hari = fn ($d) => $d->copy()->locale(app()->getLocale())->translatedFormat('l, j F');
@endphp
<x-panel id="p-waktu" :title="__('Shop hours')">
    <p @class(['wb-k', 'tutup' => ! $h->open()])><i></i>{{ $h->now() }}</p>
    <ul class="wb-m">@foreach ($h->days as $n => $d)<li @if ($n === today()->dayOfWeekIso) aria-current="date" @endif><span>{{ Hours::name($n) }}</span><b @class(['tiada' => ! $d])>{{ Hours::range($d) }}</b></li>@endforeach</ul>
    @if ($cuti)<div class="wb-c"><strong><x-ico n="kalendar" s="18" />{{ __('Also closed on') }}</strong><ul>@foreach ($cuti as [$a, $b])<li>{{ $a->equalTo($b) ? $hari($a) : __(':a to :b', ['a' => $hari($a), 'b' => $hari($b)]) }}</li>@endforeach</ul></div>@endif
    <p class="kelabu wb-n">{{ __('You can order at any time. Orders are handled when the shop is open.') }}</p>
</x-panel>
