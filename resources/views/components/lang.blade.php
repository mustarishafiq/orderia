<div class="bahasa" role="group" aria-label="{{ __('Language') }}">
@foreach (config('app.locales') as $k => $n)
<form method="post" action="{{ route('language', $k) }}">@csrf<button lang="{{ $k }}" data-ringkas="{{ ['en' => 'EN', 'ms' => 'BM'][$k] ?? $k }}" title="{{ $n }}" @if (app()->getLocale() === $k) aria-current="true" @endif><span>{{ $n }}</span></button></form>
@endforeach
</div>
