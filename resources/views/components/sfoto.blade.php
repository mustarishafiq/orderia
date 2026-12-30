{{-- Gambar produk melalui alamat awam kedai. --}}
@props(['f', 'p', 's' => null])
@if ($p?->photo)
<img {{ $attributes->class(['pic' => $s]) }} src="{{ $f->photo($p->photo) }}" alt="" @if ($s) width="{{ $s }}" height="{{ $s }}" style="--s: {{ $s }}px" @endif loading="lazy">
@else
<span {{ $attributes->class(['pic' => $s, 'w'.(($p->id ?? 0) % 5)]) }} aria-hidden="true" @if ($s) style="--s: {{ $s }}px" @endif>{{ inisial($p->name ?? '') }}</span>
@endif
