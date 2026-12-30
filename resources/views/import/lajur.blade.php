<form method="post" action="{{ route('import.update', $i) }}">@csrf @method('put')
    <p class="kelabu petua">{{ __('Left: what Orderia needs. Right: the column in your file.') }}</p>
    <div class="padan-l">@foreach ($fields as $f => [$t, $must])
        <label><span>{{ $t }}@if ($must) <small class="st b-low">{{ __('Required') }}</small>@endif</span><select name="map[{{ $f }}]" @class(['pilih' => isset($i->map[$f])])><option value="">{{ __('Not in the file') }}</option>@foreach ($sheet['head'] as $c => $h)<option value="{{ $c }}" @selected(($i->map[$f] ?? null) === $c)>{{ $h }}</option>@endforeach</select></label>
    @endforeach</div>
    <div class="{{ ($panel ?? false) ? 'panel-bawah' : 'tindak' }}">@if ($panel ?? false)<button type="button" class="bt" data-tutup><x-ico n="silang" />{{ __('Close') }}</button>@endif<button class="bt h"><x-ico n="ok" />{{ __('Check again') }}</button></div>
</form>
