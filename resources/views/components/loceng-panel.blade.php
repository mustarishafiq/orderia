@props(['b'])
<dialog class="panel lc" id="p-loceng" aria-labelledby="p-loceng-t">
    <div class="panel-atas"><h2 id="p-loceng-t">{{ __('Notifications') }}</h2><a class="bulat" href="{{ route('account') }}#notis" aria-label="{{ __('Choose notifications') }}" title="{{ __('Choose notifications') }}"><x-ico n="tetapan" /></a><button type="button" class="bulat" data-tutup aria-label="{{ __('Close') }}"><x-ico n="silang" /></button></div>
    <x-loceng-isi :b="$b" />
</dialog>
