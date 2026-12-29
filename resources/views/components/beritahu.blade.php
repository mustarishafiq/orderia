@props(['plan', 'o' => null])
@php($ways = array_unique(array_merge(...array_values($plan) ?: [[]])))
@if ($ways)
<input type="hidden" name="notify" value="0"><label class="tik beri"><input type="checkbox" name="notify" value="1" @checked(old('notify', $o?->notify ?? true))><span>{{ __('Send news to the buyer') }}<small>{{ __('Through :c, as set in Settings.', ['c' => implode(__(' and '), array_map(fn ($c) => __(\App\Models\Message::CHANNELS[$c]['name']), $ways))]) }}</small></span></label>
@endif
