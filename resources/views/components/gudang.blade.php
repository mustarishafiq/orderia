@props(['all', 'now' => null, 'any' => null, 'name' => 'warehouse', 'label' => null, 'hint' => null])
{{-- Pilih gudang. Tiada apa-apa keluar kalau kedai hanya ada satu. --}}
@if ($all->isNotEmpty())
@if ($label)<label {{ $attributes->only('class')->class('md') }}><span>{{ $label }}@if ($hint)<small>{{ $hint }}</small>@endif</span>@else<span class="pg"><x-ico n="gudang" />@endif<select name="{{ $name }}" @unless ($label) aria-label="{{ __('Warehouse') }}" @class(['pilih' => $now]) @endunless {{ $attributes->except('class') }}>@if ($any)<option value="">{{ $any }}</option>@endif @foreach ($all as $w)<option value="{{ $w->id }}" @selected((int) old($name, $now) === $w->id)>{{ $w->name }}</option>@endforeach</select>@if ($label)</label>@else</span>@endif
@endif
