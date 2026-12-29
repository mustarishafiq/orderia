@props(['u', 's' => 38])
@if ($u->photo ?? null)
<img {{ $attributes->class('muka') }} src="{{ gambar($u->photo) }}" alt="" width="{{ $s }}" height="{{ $s }}" style="--s: {{ $s }}px">
@else
<span {{ $attributes->class(['muka', 'w'.(($u->id ?? 0) % 5)]) }} aria-hidden="true" style="--s: {{ $s }}px">{{ inisial($u->name ?? '?') }}</span>
@endif
