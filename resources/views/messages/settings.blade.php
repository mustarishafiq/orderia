@php
    use App\Support\BuyerDesk;
    use App\Support\Message\BuyerText;
    use App\Support\Message\WhatsApp;
    $names = BuyerText::names();
    $demo = WhatsApp::demo();
    $ok = $wa?->works();
    $mail = BuyerDesk::mailReady();
    $mailDemo = BuyerDesk::mailDemo();
    $lang = $p['lang'];
    $good = $wa ? count(array_filter(BuyerText::ALL, fn ($k) => $wa->approved($k, $lang))) : 0;
    $all = count(BuyerText::ALL);
@endphp
<x-layout :title="__('Messages to buyers')" at="settings" :back="route('settings')">
<div class="g2 sama">
<section class="kd saluran wa-k">
    <div class="sl-atas"><i class="sl-wa"><x-ico n="wa" s="26" /></i><div><h2>WhatsApp</h2><span class="kelabu">{{ $wa && ! $wa->demo ? implode(', ', array_filter([$wa->name, $wa->number])) : __('From your own WhatsApp Business number') }}</span></div>
        <span class="st {{ ! $wa ? '' : (! $ok ? 's-out' : ($wa->demo ? 's-low' : 's-ok')) }}">{{ ! $wa ? __('Not connected') : (! $ok ? __('Connection expired') : ($wa->demo ? __('Trial mode') : __('Connected'))) }}</span></div>
    @if (! $wa)
    <p>{{ $demo ? __('Trial mode records each message here so you can see how it works. Nothing is sent.') : __('Uses the official Meta service. Meta charges your own account for each message.') }}</p>
    <div class="tindak">@if ($demo)<form method="post" action="{{ route('notices.connect') }}">@csrf<button class="bt h"><x-ico n="main" />{{ __('Start trial mode') }}</button></form>@else<button class="bt h" data-buka="p-wa"><x-ico n="sambung" />{{ __('Connect WhatsApp') }}</button>@endif</div>
    @else
    @if (! $ok)<p class="nota-kos"><x-ico n="amaran" s="18" /><span>{{ __('Meta refused the token. Connect again, and waiting messages will go out.') }}</span></p>@endif
    <dl class="sl-kira"><div><dt>{{ __('Sent, last 30 days') }}</dt><dd>{{ number_format($sum['wa'][0]) }}</dd></div><div><dt>{{ __('Not sent') }}</dt><dd @class(['turun' => $sum['wa'][1]])>{{ number_format($sum['wa'][1]) }}</dd></div><div><dt>{{ __('Approved by Meta') }}</dt><dd>{{ __(':a of :b', ['a' => $good, 'b' => $all]) }}</dd></div></dl>
    <div class="tindak">
        @if (! $wa->demo && $good < $all && $ok)<form method="post" action="{{ route('notices.templates') }}">@csrf<button class="bt h"><x-ico :n="$wa->unsent($lang) ? 'hantar' : 'semula'" />{{ $wa->unsent($lang) ? __('Send for approval') : __('Check approval') }}</button></form>@endif
        @if (! $wa->demo)<button class="bt" data-buka="p-hook"><x-ico n="sambung" />{{ $wa->hook_at ? __('Replies and delivery news: on') : __('Set up replies and delivery news') }}</button>@endif
        @if (! $demo)<button @class(['bt', 'h' => ! $ok]) data-buka="p-wa"><x-ico n="ubah" />{{ $wa->demo ? __('Use a real number') : __('Change number') }}</button>@endif
        <button class="bt x" data-buka="p-putus"><x-ico n="silang" />{{ __('Disconnect') }}</button></div>
    @endif
</section>
<section class="kd saluran mel-k">
    <div class="sl-atas"><i class="sl-mail"><x-ico n="mel" s="26" /></i><div><h2>{{ __('Email') }}</h2><span class="kelabu">{{ __('Sent as :n', ['n' => $team->name]) }}</span></div>
        <span class="st {{ ! $mail ? '' : ($mailDemo ? 's-low' : 's-ok') }}">{{ ! $mail ? __('Not set up') : ($mailDemo ? __('Trial mode') : __('Ready')) }}</span></div>
    @if ($mail)
    <dl class="sl-kira"><div><dt>{{ __('Sent, last 30 days') }}</dt><dd>{{ number_format($sum['mail'][0]) }}</dd></div><div><dt>{{ __('Not sent') }}</dt><dd @class(['turun' => $sum['mail'][1]])>{{ number_format($sum['mail'][1]) }}</dd></div><div><dt>{{ __('Replies go to') }}</dt><dd class="kecil-t">{{ $p['reply'] ?: __('Not set') }}</dd></div></dl>
    <p class="kelabu">{{ $mailDemo ? __('Emails are only written to the server log in this mode.') : __('Only orders with an email address get one.') }}</p>
    @else<p>{{ __('The email server is not set on this server yet. See the README.') }}</p>@endif
</section>
</div>
<form method="post" class="kd jadual-kd">@csrf @method('put')
    <div class="kh kh-l"><div><h2>{{ __('What buyers are told') }}</h2><p class="kelabu">{{ __('Manual orders only. Marketplaces already tell their own buyers.') }}</p></div><a class="ln" href="{{ route('messages') }}">{{ __('See sent messages') }}<x-ico n="kanan" s="16" /></a></div>
    <div class="berita">
        @foreach ($names as $k => [$n, $when])
        @php($st = $wa && ! $wa->demo ? $wa->template($k, $lang) : null)
        <div class="br"><i class="b-{{ $k }}"><x-ico :n="BuyerText::ICONS[$k]" /></i><div><strong>{{ $n }}</strong><span class="kelabu">{{ $when }}</span>@if ($wa && ! $wa->demo && $st !== 'APPROVED')<span class="st {{ in_array($st, [null, 'PENDING', 'IN_APPEAL'], true) ? 's-low' : 's-out' }}">{{ $st === null ? __('Not sent to Meta yet') : (in_array($st, ['PENDING', 'IN_APPEAL'], true) ? __('Waiting for Meta') : __('Refused by Meta')) }}</span>@endif</div>
            <button type="button" class="bt lihat" data-buka="p-m-{{ $k }}"><x-ico n="mata" /><span>{{ __('Preview') }}</span></button>
            @foreach (\App\Models\Message::CHANNELS as $ch => $c)<label class="suis"><input type="checkbox" role="switch" name="on[{{ $k }}][{{ $ch }}]" value="1" @checked($errors->any() ? old("on.$k.$ch") : ! empty($p['on'][$k][$ch]))><span>{{ $c['name'] }}<span class="sr">, {{ $n }}</span></span></label>@endforeach</div>
        @endforeach
    </div>
    <div class="br-bawah"><label class="md">{{ __('Message language') }}<select name="lang"><option value="ms" @selected(old('lang', $lang) === 'ms')>Bahasa Melayu</option><option value="en" @selected(old('lang', $lang) === 'en')>English</option></select></label>
        <label class="md"><span>{{ __('Email for replies') }} <small>{{ __('(optional)') }}</small></span><input name="reply" type="email" maxlength="190" autocomplete="off" value="{{ old('reply', $p['reply']) }}"></label>
        <button class="bt h"><x-ico n="ok" />{{ __('Save') }}</button></div>
</form>
@foreach ($names as $k => [$n])
@php([$tt, $body] = BuyerText::fill($k, $lang, BuyerText::sample($team, $lang, $k)))
<x-panel id="p-m-{{ $k }}" :title="$n">
    <div class="telefon" lang="{{ $lang }}"><div class="gelembung">{!! nl2br(e($body)) !!}<br><br>{{ BuyerText::stop($lang) }}<small>10:24</small></div></div>
    <p class="kelabu jarak-a">{{ __('The email has the same text, with the title ":t".', ['t' => $tt]) }}</p>
    <form method="post" action="{{ route('notices.test') }}" class="cuba">@csrf<input type="hidden" name="kind" value="{{ $k }}">
        <h3>{{ __('Send a sample to yourself') }}</h3>
        <div class="medan2"><label class="md">{{ __('Send through') }}<select name="channel">@if ($ok)<option value="wa">WhatsApp</option>@endif<option value="mail">{{ __('Email') }}</option></select></label>
        <label class="md">{{ __('Phone or email') }}<input name="to" required maxlength="190" autocomplete="off" value="{{ $ok ? nomborTelefon($team->phone) : auth()->user()->email }}"></label></div>
        <div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="silang" />{{ __('Close') }}</button><button class="bt h"><x-ico n="hantar" />{{ __('Send sample') }}</button></div></form></x-panel>
@endforeach
@if (! $demo)
<x-panel id="p-wa" :title="__('Connect WhatsApp')" wide><form method="post" action="{{ route('notices.connect') }}" autocomplete="off">@csrf
    <p class="kelabu">{{ __('Copy these from your app at Meta for Developers. The README shows each step.') }}</p>
    <div class="medan2">
        <label class="md">{{ __('Phone number ID') }}<input name="phone_id" required inputmode="numeric" pattern="[0-9]{5,30}" value="{{ old('phone_id', $wa && ! $wa->demo ? $wa->phone_id : '') }}"></label>
        <label class="md">{{ __('WhatsApp Business account ID') }}<input name="account_id" required inputmode="numeric" pattern="[0-9]{5,30}" value="{{ old('account_id', $wa && ! $wa->demo ? $wa->account_id : '') }}"></label>
        <label class="md">{{ __('Permanent access token') }}<input name="token" type="password" required maxlength="1000" autocomplete="new-password"></label>
        <label class="md">{{ __('App secret') }}<input name="secret" type="password" required pattern="[0-9a-f]{32}" autocomplete="new-password"></label></div>
    <p class="nota-kos"><x-ico n="amaran" s="18" /><span>{{ __('Both are stored encrypted and never shown again.') }}</span></p>
    <div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="kiri" />{{ __('Go back') }}</button><button class="bt h"><x-ico n="sambung" />{{ __('Check and connect') }}</button></div></form></x-panel>
@endif
@if ($wa)
@if (! $wa->demo)
<x-panel id="p-hook" :title="__('Replies and delivery news')">
    <p>{{ __('Brings buyer replies into Buyer chats, and shows when a message arrives or is read. Paste these into the WhatsApp webhook page at Meta, then tick "messages". If you also answer from the WhatsApp Business app, tick "smb_message_echoes" too.') }}</p>
    @foreach ([[__('Callback URL'), route('webhooks.whatsapp', $wa->hook)], [__('Verify token'), $wa->verify]] as [$n, $v])<div class="salin-b"><label class="md">{{ $n }}<input readonly value="{{ $v }}"></label><button type="button" class="bt" data-salin="{{ $v }}"><x-ico n="salin" /><span>{{ __('Copy') }}</span></button></div>@endforeach
    <div class="panel-bawah"><button type="button" class="bt h" data-tutup><x-ico n="ok" />{{ __('Done') }}</button></div></x-panel>
@endif
<x-panel id="p-putus" :title="__('Disconnect WhatsApp?')"><form method="post" action="{{ route('notices.off') }}">@csrf @method('delete')
    <p>{{ __('Buyers stop getting WhatsApp messages. Your choices below are kept for when you connect again.') }}</p>
    <div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="kiri" />{{ __('Stay connected') }}</button><button class="bt m"><x-ico n="silang" />{{ __('Disconnect') }}</button></div></form></x-panel>
@endif
</x-layout>
