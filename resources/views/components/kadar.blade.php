@props(['r' => null, 'usual' => null, 'id' => 'k'])
{{-- Kadar komisen. usual ialah tulisan kadar kedai, kalau pilihan "ikut kadar biasa" dibenarkan. --}}
@php($k = $r?->com_kind ?? ($usual === null ? 'percent' : 'usual'))
<fieldset class="cps kadar"><legend>{{ __('Commission rate') }}</legend>
    <div>@if ($usual !== null)<label class="cp"><input type="radio" name="com_kind" value="usual" @checked($k === 'usual')><span>{{ __('Usual rate, :r', ['r' => $usual]) }}</span></label>@endif<label class="cp"><input type="radio" name="com_kind" value="percent" @checked($k === 'percent')><span>{{ __('Percent') }}</span></label><label class="cp"><input type="radio" name="com_kind" value="unit" @checked($k === 'unit')><span>{{ __('RM per unit') }}</span></label></div>
    <label class="kadar-n"><span class="sr">{{ __('Commission rate') }}</span><b class="k-rm">RM</b><input name="com_value" inputmode="decimal" pattern="[0-9]+(\.[0-9]{1,2})?" autocomplete="off" value="{{ $r?->com_kind ? rtrim(rtrim(number_format($r->com_value / 100, 2, '.', ''), '0'), '.') : '' }}"><b class="k-pc">%</b></label>
</fieldset>
