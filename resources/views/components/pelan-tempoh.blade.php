{{-- Bulanan atau tahunan. --}}
@props(['plans', 'm' => 1])
@php($jimat = $plans->max(fn ($p) => $p->saves()))
@if ($plans->contains(fn ($p) => $p->year))<div class="tp-t" role="radiogroup" aria-label="{{ __('How often to pay') }}"><label><input type="radio" name="months" value="1" @checked($m === 1)><span>{{ __('Monthly') }}</span></label><label><input type="radio" name="months" value="12" @checked($m === 12)><span>{{ __('Yearly') }}@if ($jimat)<em>{{ __('Save :n%', ['n' => $jimat]) }}</em>@endif</span></label></div>@else<input type="hidden" name="months" value="1">@endif
