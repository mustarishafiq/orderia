@props(['p' => null, 'name' => '', 's' => 52])
@if ($p?->photo)
<img {{ $attributes->class('pic') }} src="{{ gambar($p->photo) }}" alt="" width="{{ $s }}" height="{{ $s }}" style="--s: {{ $s }}px" loading="lazy">
@else
<span {{ $attributes->class(['pic', 'w'.(($p->id ?? 0) % 5)]) }} aria-hidden="true" style="--s: {{ $s }}px">{{ inisial($p->name ?? $name) }}</span>
@endif
