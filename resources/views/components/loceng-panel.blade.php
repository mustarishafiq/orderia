@props(['b'])
<dialog class="panel lc" id="p-loceng" aria-labelledby="p-loceng-t">
    <div class="panel-atas"><h2 id="p-loceng-t">{{ __('Notifications') }}</h2><a class="bulat" href="{{ route('alerts.settings') }}" aria-label="{{ __('Choose notifications') }}" title="{{ __('Choose notifications') }}"><x-ico n="tetapan" /></a><button type="button" class="bulat" data-tutup aria-label="{{ __('Close') }}"><x-ico n="silang" /></button></div>
    <x-loceng-isi :b="$b" />
    @if (! auth()->user()->devices()->exists() && ! \App\Support\Nudge::prefs(auth()->user())['mail'])<div class="lc-k"><a class="bt lc-j" href="{{ route('alerts.settings') }}"><x-ico n="telefon" />{{ __('Get on phone or email') }}</a></div>@endif
</dialog>
