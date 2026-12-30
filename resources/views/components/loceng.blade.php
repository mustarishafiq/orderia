@props(['b'])
@php($n = $b->unread())
<button type="button" class="bulat lc-b" data-loceng="{{ route('alerts') }}" data-seen="{{ route('alerts.seen') }}" data-kunci="{{ csrf_token() }}" aria-haspopup="dialog" aria-label="{{ __('Notifications') }}"><x-ico n="loceng" s="23" /><b data-bil="{{ $n }}" aria-live="polite" @if (! $n) hidden @endif>{{ $n > 9 ? '9+' : $n }}</b></button>
