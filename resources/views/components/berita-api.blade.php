{{-- Pilihan berita untuk satu webhook. --}}
@props(['events', 'on'])
<fieldset class="dv-e"><legend>{{ __('Tell it about') }}</legend>
    @foreach ($events as $k => [$i, $n, $d])<label><input type="checkbox" name="events[]" value="{{ $k }}" @checked(in_array($k, (array) $on, true))><x-ico :n="$i" s="18" /><span><strong>{{ $n }}</strong><small>{{ $d }}</small></span></label>@endforeach</fieldset>
