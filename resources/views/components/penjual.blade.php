@props(['all', 'now' => null, 'name' => 'seller'])
{{-- Pilih ejen atau staf yang bawa jualan. Tiada apa-apa keluar kalau kedai tak guna komisen. --}}
@if ($all->isNotEmpty())
<label {{ $attributes->only('class')->class('md') }}><span>{{ __('Seller') }}</span><select name="{{ $name }}" {{ $attributes->except('class') }}><option value="">{{ __('No seller') }}</option>@foreach ($all as $s)<option value="{{ $s->id }}" @selected((int) old($name, $now) === $s->id)>{{ $s->name }}</option>@endforeach</select></label>
@endif
