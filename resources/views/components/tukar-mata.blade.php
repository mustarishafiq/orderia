@props(['url', 'p', 'c', 'most'])
{{-- Pilih berapa RM mahu ditukar. Kiraan mata dibuat dalam app.js. --}}
@php($least = \App\Support\PointDesk::least($p))
<form method="post" action="{{ $url }}" class="mg-t" data-tukar-mata="{{ $p->value }}" data-baki="{{ $c->points }}">@csrf
    <div class="mg-r"><label for="tukar-rm">{{ __('Code value (RM)') }}</label><div class="bil"><button type="button" class="bt x" data-kurang aria-label="{{ __('Less') }}"><x-ico n="tolak" /></button><input id="tukar-rm" type="number" name="rm" required inputmode="numeric" min="{{ $least }}" max="{{ $most }}" value="{{ $most }}"><button type="button" class="bt l" data-lebih aria-label="{{ __('More') }}"><x-ico n="tambah" /></button></div></div>
    <p class="kelabu" data-tm role="status"></p>
    {{ $slot }}
</form>
