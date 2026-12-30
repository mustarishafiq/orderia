@php($ini = old('borang') === ($x ? 'k'.$x->id : 'baru'))
@php($f = fn (string $k, $v) => old('borang') === ($x?->id ? "k$x->id" : 'baru') ? old($k) : $v)
@php($rm = fn ($v) => $v ? number_format($v / 100, 2, '.', '') : '')
<input type="hidden" name="borang" value="{{ $x ? "k$x->id" : 'baru' }}">@if ($errors->any() && old('borang') === ($x ? "k$x->id" : 'baru'))<div data-buka-terus class="mesej salah dalam"><x-ico n="amaran" /><span>{{ $errors->first() }}</span></div>@endif
<div class="medan2">
    <label class="md">{{ __('Code') }}<input name="code" required minlength="3" maxlength="20" pattern="[A-Za-z0-9][A-Za-z0-9\-]+" autocapitalize="characters" autocomplete="off" spellcheck="false" class="kod-w" placeholder="RAYA10" value="{{ $f('code', $x?->code) }}"></label>
    <x-potongan :x="$x" :lama="$ini" />
    <label class="md">{{ __('Starts') }}<input type="date" name="starts_on" required value="{{ $f('starts_on', ($x?->starts_on ?? today())->toDateString()) }}"></label>
    <label class="md"><span>{{ __('Last day') }} <small>{{ __('(optional)') }}</small></span><input type="date" name="ends_on" value="{{ $f('ends_on', $x?->ends_on?->toDateString()) }}"></label>
    <label class="md"><span>{{ __('Minimum spend (RM)') }} <small>{{ __('(optional)') }}</small></span><input name="min_spend" inputmode="decimal" pattern="[0-9]+(\.[0-9]{1,2})?" placeholder="{{ __('No minimum') }}" value="{{ $f('min_spend', $rm($x?->min_spend)) }}"></label>
    <label class="md" data-had-off><span>{{ __('Most it can take off (RM)') }} <small>{{ __('(optional)') }}</small></span><input name="max_off" inputmode="decimal" pattern="[0-9]+(\.[0-9]{1,2})?" placeholder="{{ __('No limit') }}" value="{{ $f('max_off', $rm($x?->max_off)) }}"></label>
    <label class="md"><span>{{ __('Uses in total') }} <small>{{ __('(optional)') }}</small></span><input name="max_uses" type="number" min="1" inputmode="numeric" placeholder="{{ __('No limit') }}" value="{{ $f('max_uses', $x?->max_uses) }}"></label>
    <label class="md"><span>{{ __('Uses per buyer') }} <small>{{ __('(optional)') }}</small></span><input name="per_buyer" type="number" min="1" inputmode="numeric" placeholder="{{ __('No limit') }}" value="{{ $f('per_buyer', $x?->per_buyer) }}"></label>
</div>
