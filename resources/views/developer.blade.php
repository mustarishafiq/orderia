@php($baru = session('key'))
<x-layout :title="__('API and webhooks')" at="settings" :back="route('settings')">
<section class="kd bk-a dv-a">
    <i><x-ico n="sambung" s="28" /></i>
    <div><h2>{{ __('Connect your own website') }}</h2><p>{{ __('Orders from your website come in by themselves, and your website hears when they are sent.') }}</p></div>
    <a @class(['bt', 'h' => $keys->isNotEmpty()]) href="{{ route('docs') }}" target="_blank" rel="noopener"><x-ico n="nota" />{{ __('Open the guide') }}</a>
</section>
@if ($baru)
<section class="kd dv-k" role="status"><i class="ikon-g w-hi"><x-ico n="kunci" s="21" /></i><div><h2>{{ __('Copy the key for :n now', ['n' => $baru['name']]) }}</h2><p>{{ __('It is shown only once. Give it to the person who builds your website.') }}</p></div>
    <div class="salin-m"><input readonly value="{{ $baru['full'] }}" aria-label="{{ __('API key') }}"><button type="button" data-salin="{{ $baru['full'] }}" title="{{ __('Copy') }}"><x-ico n="salin" /><span class="sr">{{ __('Copy') }}</span></button></div></section>
@endif
<section class="kd dv-o"><i class="ikon-g kc"><x-ico n="troli" s="22" /></i><div><h2>{{ __('Using WooCommerce?') }}</h2><p class="kelabu">{{ __('Install this plugin in WordPress and paste one key. No code needed.') }}</p></div><a class="bt" href="{{ route('docs.woo') }}"><x-ico n="turun" />{{ __('Download plugin') }}</a></section>
<div class="g2 sama dv-g">
<section class="kd jadual-kd"><div class="la-h kh"><div><h2>{{ __('API keys') }}</h2><p class="kelabu">{{ __('Let another system in') }}</p></div><button type="button" @class(['bt', 'h' => $keys->isEmpty(), 'l' => $keys->isNotEmpty()]) data-buka="p-kunci"><x-ico n="tambah" />{{ __('New key') }}</button></div>
    @forelse ($keys as $k)
    <div class="bk-b"><i class="ikon-g {{ $k->write ? 'ka' : 'kc' }}"><x-ico n="kunci" s="20" /></i><div><strong>{{ $k->name }}</strong><small>{{ $k->used_at ? __('Last used :d', ['d' => bila($k->used_at)]) : __('Not used yet') }}</small><small>{{ $k->write ? __('Reads and makes orders') : __('Reads only') }}, {{ __('ends in :t', ['t' => $k->tail]) }}</small></div>
        <button type="button" class="bt dv-i" data-buka="p-k{{ $k->id }}" aria-label="{{ __('Delete key :n', ['n' => $k->name]) }}" title="{{ __('Delete') }}"><x-ico n="silang" /></button></div>
    @empty
    <div class="kosong"><x-ico n="kunci" s="36" /><strong>{{ __('No keys yet') }}</strong><p>{{ __('Your website needs a key to send orders here.') }}</p></div>
    @endforelse
</section>
<section class="kd jadual-kd"><div class="la-h kh"><div><h2>{{ __('Webhooks') }}</h2><p class="kelabu">{{ __('Tell another system what happens here') }}</p></div><button type="button" class="bt l" data-buka="p-hook"><x-ico n="tambah" />{{ __('New webhook') }}</button></div>
    @forelse ($hooks as $h)@php([$t, $w] = $h->stage())
    <div class="bk-b dv-b"><i class="ikon-g {{ $h->broken_at ? 'w-me' : 'kb' }}"><x-ico :n="$h->broken_at ? 'amaran' : 'hantar'" s="20" /></i><div><strong>{{ $h->host() }}</strong><small>{{ trans_choice(':n event|:n events', count($h->events), ['n' => count($h->events)]) }}@if ($h->broken_at), {{ __('stopped :d', ['d' => bila($h->broken_at)]) }}@elseif ($h->sent_at), {{ __('last received :d', ['d' => bila($h->sent_at)]) }}@endif</small></div>
        <span class="st {{ $w }}">{{ $t }}</span><button type="button" class="bt dv-i" data-buka="p-h{{ $h->id }}" aria-label="{{ __('Settings for :n', ['n' => $h->host()]) }}" title="{{ __('Settings') }}"><x-ico n="tetapan" /></button></div>
    @empty
    <div class="kosong"><x-ico n="hantar" s="36" /><strong>{{ __('No webhooks yet') }}</strong><p>{{ __('Add one if your website should know when an order is paid or shipped.') }}</p></div>
    @endforelse
</section>
</div>
@if ($hooks->isNotEmpty() || $sends->isNotEmpty())
<section class="kd jadual-kd" id="sends">
    <div class="atas-k dv-t"><h2>{{ __('What was sent') }}</h2><nav class="tabs" aria-label="{{ __('What was sent') }}"><a href="{{ route('developer') }}#sends" @if ($show === 'all') aria-current="page" @endif>{{ __('All') }}</a><a @class(['merah' => $failed]) href="{{ route('developer', ['show' => 'failed']) }}#sends" @if ($show === 'failed') aria-current="page" @endif>{{ __('Not sent') }}@if ($failed)<em>{{ number_format($failed) }}</em>@endif</a></nav></div>
    @if ($sends->isEmpty())
    <div class="kosong besar"><x-ico :n="$show === 'failed' ? 'ok' : 'hantar'" s="40" /><strong>{{ $show === 'failed' ? __('Everything arrived.') : __('Nothing sent yet.') }}</strong><p>{{ $show === 'failed' ? __('Events that do not arrive show up here with the reason.') : __('Send a test, or wait for the next order.') }}</p></div>
    @else
    @if ($show === 'failed' && $fresh > 1)<div class="lagi-s"><p class="kelabu">{{ __('Press the reason to read it in full.') }}</p><form method="post" action="{{ route('developer.all') }}">@csrf<button class="bt l"><x-ico n="hantar" />{{ __('Send all again') }}</button></form></div>@endif
    <div class="mesej2">@foreach ($sends as $s)
        @php([$t, $w] = $s->stage())
        @php($nama = \App\Support\HookDesk::name($s->event))
        @php($lagi = $s->status === 'failed' && $s->event !== 'ping' && $s->hook->active && ! $s->hook->broken_at ? route('developer.again', $s) : null)
        <div class="psn"><i class="ikon-g {{ $s->status === 'failed' ? 'w-me' : 'ka' }}"><x-ico :n="$events[$s->event][0] ?? 'main'" s="20" /></i>
            <div><strong>{{ $nama }}@if ($s->about()) <span class="dv-n">{{ $s->about() }}</span>@endif</strong>@if ($s->error)<button type="button" @class(['sbb', 'turun' => $s->status === 'failed']) data-sebab="{{ $s->error }}" data-siapa="{{ trim($nama.' '.$s->about()) }}" data-apa="{{ trans_choice('Tried :n time|Tried :n times', $s->attempts, ['n' => $s->attempts]) }}" data-alamat="{{ $s->hook->host() }}" data-lagi="{{ $lagi }}" aria-haspopup="dialog"><x-ico n="amaran" s="16" /><span>{{ $s->error }}</span></button>@else<span class="kelabu">{{ $s->hook->host() }}</span>@endif</div>
            <div class="hujung"><span class="st {{ $w }}">{{ $t }}</span><small class="kelabu">{{ bila($s->created_at) }}</small></div></div>@endforeach</div>
    @endif
    {{ $sends->fragment('sends')->links('pager') }}
</section>
@endif
<x-panel id="p-kunci" :title="__('New API key')"><form method="post" action="{{ route('developer.key') }}">@csrf
    <label class="md">{{ __('What is it for?') }}<input name="name" required maxlength="60" placeholder="{{ __('Example: our website') }}" value="{{ old('name') }}"></label>
    <fieldset class="dv-p"><legend>{{ __('What can it do?') }}</legend>
        @foreach ([['1', 'ubah', __('Read and make orders'), __('For a website that sells')], ['0', 'mata', __('Read only'), __('For reports and dashboards')]] as [$v, $i, $n, $d])<label><input type="radio" name="write" value="{{ $v }}" @checked(old('write', '1') === $v)><i class="ikon-g {{ $v ? 'ka' : 'kc' }}"><x-ico :n="$i" s="20" /></i><span><strong>{{ $n }}</strong><small>{{ $d }}</small></span></label>@endforeach</fieldset>
    <x-password name="current" id="kunci-c" :label="__('Current password')" />
    <p class="kelabu">{{ __('Both kinds can read customer names, phone numbers and addresses.') }}</p>
    <div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="silang" />{{ __('Close') }}</button><button class="bt h"><x-ico n="kunci" />{{ __('Make the key') }}</button></div></form></x-panel>
@foreach ($keys as $k)
<x-panel id="p-k{{ $k->id }}" :title="__('Delete key :n?', ['n' => $k->name])"><form method="post" action="{{ route('developer.key.drop', $k) }}">@csrf @method('delete')
    <p>{{ __('The system that uses it stops working right away. Orders it already sent stay here.') }}</p>
    <div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="kiri" />{{ __('Keep it') }}</button><button class="bt h"><x-ico n="silang" />{{ __('Delete') }}</button></div></form></x-panel>
@endforeach
<x-panel id="p-hook" :title="__('New webhook')" wide><form method="post" action="{{ route('developer.hook') }}">@csrf
    <label class="md">{{ __('Address to send to') }}<input name="url" type="url" required maxlength="500" placeholder="https://" value="{{ old('url') }}" autocapitalize="none" spellcheck="false"></label>
    <x-berita-api :events="$events" :on="old('events', ['order.created', 'order.paid', 'order.shipped', 'order.cancelled'])" />
    <x-password name="current" id="hook-c" :label="__('Current password')" />
    <p class="kelabu">{{ __('Order events carry the customer\'s name, phone number and address, so only use an address you own.') }}</p>
    <div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="silang" />{{ __('Close') }}</button><button class="bt h"><x-ico n="tambah" />{{ __('Add') }}</button></div></form></x-panel>
@foreach ($hooks as $h)
<x-panel id="p-h{{ $h->id }}" :title="$h->host()" wide>
    @if ($h->broken_at)<p class="nota-kos dv-w"><x-ico n="amaran" s="18" /><span>{{ __('It stopped answering, so nothing is sent now. Fix it on the other side, then save to start again.') }}</span></p>@endif
    <div class="dv-u"><span>{{ $h->url }}</span><form method="post" action="{{ route('developer.test', $h) }}">@csrf<button class="bt l"><x-ico n="hantar" />{{ __('Send a test') }}</button></form></div>
    <form method="post" action="{{ route('developer.hook.save', $h) }}" id="f-h{{ $h->id }}">@csrf @method('put')
        <label class="suis dv-s"><input type="checkbox" role="switch" name="active" value="1" @checked($h->active)><span>{{ __('Send events') }}</span></label>
        <x-berita-api :events="$events" :on="$h->events" /></form>
    @if ($h->api_key_id)<p class="kelabu dv-r">{{ __('Made by the system that uses key :n. It keeps the secret by itself.', ['n' => $keys->firstWhere('id', $h->api_key_id)?->name]) }}</p>@else
    <div class="md dv-r"><span>{{ __('Secret to check that it comes from us') }}</span><div class="salin-m"><input readonly value="{{ $h->secret }}" aria-label="{{ __('Secret') }}"><button type="button" data-salin="{{ $h->secret }}" title="{{ __('Copy') }}"><x-ico n="salin" /><span class="sr">{{ __('Copy') }}</span></button></div>
        <form method="post" action="{{ route('developer.secret', $h) }}">@csrf<button class="ln"><x-ico n="semula" s="16" />{{ __('Make a new secret') }}</button></form></div>
    @endif
    <div class="panel-bawah"><button type="button" class="bt x" data-buka="p-x{{ $h->id }}"><x-ico n="silang" />{{ __('Delete') }}</button><button class="bt h" form="f-h{{ $h->id }}"><x-ico n="ok" />{{ __('Save') }}</button></div></x-panel>
<x-panel id="p-x{{ $h->id }}" :title="__('Delete this webhook?')"><form method="post" action="{{ route('developer.hook.save', $h) }}">@csrf @method('delete')
    <p>{{ __(':h no longer hears about orders, and its sending record is deleted.', ['h' => $h->host()]) }}</p>
    <div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="kiri" />{{ __('Keep it') }}</button><button class="bt h"><x-ico n="silang" />{{ __('Delete') }}</button></div></form></x-panel>
@endforeach
@if ($sends->contains(fn ($s) => $s->error))<x-sebab />@endif
</x-layout>
