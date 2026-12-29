@if (session('ok') || $errors->any())
<div @class(['mesej', 'salah' => $errors->any()]) role="{{ $errors->any() ? 'alert' : 'status' }}">
    <x-ico :n="$errors->any() ? 'amaran' : 'ok'" /><div>@if ($errors->any())@foreach (array_unique($errors->all()) as $e)<p>{{ $e }}</p>@endforeach @else<p>{{ session('ok') }}</p>@endif</div>
    <button type="button" class="bulat" data-buang aria-label="{{ __('Close message') }}"><x-ico n="silang" s="18" /></button>
</div>
@endif
