@php
    use App\Support\Bell;
    $kum = ['order' => ['order', 'ka', __('New orders and orders with a problem')], 'stock' => ['kotak', 'kb', __('Products running low and late purchases')], 'money' => ['duit', 'w-hi', __('Payments, COD and e-Invoices')], 'link' => ['sambung', 'kc', __('Marketplace, courier or WhatsApp disconnected')]];
    $cara = ['urgent' => ['amaran', 'w-me', __('Urgent alerts'), __('Marketplace disconnected, stock run out, buyer wants to cancel')], 'new' => ['order', 'ka', __('New orders'), __('Grouped, at most once every 30 minutes')], 'daily' => ['jam', 'kb', __('Morning summary'), __('At 8, yesterday\'s sales and what to do today')]];
@endphp
<x-layout :title="__('Notifications')" at="account" :back="route('account')">
<div class="g2 sama nt">
<div class="gl">
<section class="kd" id="push" data-push="{{ $key }}" data-simpan="{{ route('alerts.device') }}" data-kunci="{{ csrf_token() }}">
    <div class="kh"><h2>{{ __('Phone and computer') }}</h2>@if ($devices->isNotEmpty())<form method="post" action="{{ route('alerts.test') }}">@csrf<button class="bt" name="way" value="push"><x-ico n="hantar" />{{ __('Send a test') }}</button></form>@endif</div>
    <div class="nt-h" data-k="off" hidden><i><x-ico n="loceng" s="26" /></i><div><strong>{{ __('Get told even when Orderia is closed') }}</strong><p>{{ __('Turn it on once on every phone or computer that should get notifications.') }}</p></div><button type="button" class="bt h" data-hidup><x-ico n="loceng" />{{ __('Turn on for this device') }}</button></div>
    <div class="nt-h" data-k="ios" hidden><i><x-ico n="tambah" s="26" /></i><div><strong>{{ __('Put Orderia on your Home Screen first') }}</strong><p>{{ __('In Safari, press Share, then Add to Home Screen. Open Orderia from its new icon and come back to this page.') }}</p></div></div>
    <div class="nt-h" data-k="blocked" hidden><i class="me"><x-ico n="amaran" s="26" /></i><div><strong>{{ __('Notifications are blocked') }}</strong><p>{{ __('Allow notifications for this site in the browser settings, then open this page again.') }}</p></div></div>
    <div class="nt-h" data-k="none" hidden><i class="me"><x-ico n="amaran" s="26" /></i><div><strong>{{ __('This browser cannot show notifications') }}</strong><p>{{ __('Open Orderia through its https address in an up-to-date Chrome, Edge, Firefox or Safari.') }}</p></div></div>
    <p class="nota-kos" data-k="fail" hidden><x-ico n="amaran" s="18" /><span>{{ __('This device could not be connected. Check the internet and try again.') }}</span></p>
    @if ($devices->isNotEmpty())
    <div class="nt-p">@foreach ($devices as $d)<div data-peranti="{{ $d->id === $here ? 'ini' : '' }}"><i class="ikon-g {{ $d->failed_at ? 'w-me' : 'w-hi' }}"><x-ico :n="preg_match('/Android|iPhone|iPad/', $d->name) ? 'telefon' : 'skrin'" s="21" /></i><span><strong>{{ $d->name }}</strong><small>{{ $d->failed_at ? __('Last notification did not arrive') : ($d->id === $here ? __('This device') : __('Added :d', ['d' => tarikh($d->created_at)])) }}</small></span><form method="post" action="{{ route('alerts.forget', $d->id) }}" @if ($d->id === $here) data-tutup-push @endif>@csrf @method('delete')<button class="bt" aria-label="{{ __('Turn off :n', ['n' => $d->name]) }}"><x-ico n="silang" />{{ __('Turn off') }}</button></form></div>@endforeach</div>
    <form class="lc-p" method="post" action="{{ route('alerts.send') }}">@csrf @method('put')<input type="hidden" name="way" value="push">
        @foreach ($cara as $k => [$i, $w, $t, $d])<label class="suis"><i class="ikon-g {{ $w }}"><x-ico :n="$i" s="21" /></i><span><strong>{{ $t }}</strong><small>{{ $d }}</small></span><input type="checkbox" name="on[]" value="{{ $k }}" data-hantar @checked(in_array($k, $p['push'], true))></label>@endforeach
    </form>
    @endif
</section>
<section class="kd">
    <div class="kh"><h2>{{ __('Email') }}</h2><form method="post" action="{{ route('alerts.test') }}">@csrf<button class="bt" name="way" value="mail"><x-ico n="hantar" />{{ __('Send a test') }}</button></form></div>
    <p class="kelabu">{{ __('Sent to :to', ['to' => $me->email]) }}</p>
    @if ($log)<p class="nota-kos"><x-ico n="amaran" s="18" /><span>{{ __('This server only writes emails to a file. Set up email on the server first.') }}</span></p>@endif
    <form class="lc-p" method="post" action="{{ route('alerts.send') }}">@csrf @method('put')<input type="hidden" name="way" value="mail">
        @foreach (Arr::only($cara, ['urgent', 'daily']) as $k => [$i, $w, $t, $d])<label class="suis"><i class="ikon-g {{ $w }}"><x-ico :n="$i" s="21" /></i><span><strong>{{ $t }}</strong><small>{{ $d }}</small></span><input type="checkbox" name="on[]" value="{{ $k }}" data-hantar @checked(in_array($k, $p['mail'], true))></label>@endforeach
    </form>
</section>
</div>
<div class="gl">
<section class="kd"><h2>{{ __('What you want to know about') }}</h2><p class="kelabu">{{ __('For the bell, phone and email.') }}</p><form class="lc-p" method="post" action="{{ route('alerts') }}">@csrf @method('put')
    @foreach (Bell::groups($me) as $g)@php([$i, $w, $d] = $kum[$g])<label class="suis"><i class="ikon-g {{ $w }}"><x-ico :n="$i" s="21" /></i><span><strong>{{ Bell::groupName($g) }}</strong><small>{{ $d }}</small></span><input type="checkbox" name="on[]" value="{{ $g }}" data-hantar @checked(! in_array($g, $me->bell['off'] ?? [], true))></label>
    @endforeach</form></section>
<section class="kd"><h2>{{ __('Quiet hours') }}</h2><form class="lc-p" method="post" action="{{ route('alerts.send') }}">@csrf @method('put')<input type="hidden" name="way" value="quiet"><label class="suis"><i class="ikon-g kc"><x-ico n="bulan" s="21" /></i><span><strong>{{ __('From 11 pm to 7 am') }}</strong><small>{{ __('What happens at night is sent in the morning') }}</small></span><input type="checkbox" name="on[]" value="quiet" data-hantar @checked($p['quiet'])></label></form></section>
</div>
</div>
</x-layout>
