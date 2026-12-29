<div class="bahasa" role="group" aria-label="{{ __('Language') }}">
@foreach (config('app.locales') as $k => $n)
<form method="post" action="{{ route('language', $k) }}">@csrf<button lang="{{ $k }}" @if (app()->getLocale() === $k) aria-current="true" @endif>{{ $n }}</button></form>
@endforeach
</div>
