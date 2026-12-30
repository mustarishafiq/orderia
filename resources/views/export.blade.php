@php
    use App\Support\ExportDesk;
    $jalan = $x?->status === 'running' ? $x : null;
    $gagal = $x?->status === 'failed' ? $x : null;
    $langkah = count($files) + 1;
    $kira = $ok && ! $jalan ? $ok->counts : $n;
@endphp
<x-layout :title="__('Export all data')" at="settings" :back="route('settings')">
<section @class(['kd', 'bk-a', 'xe-a', 'bk-m' => $gagal]) @if ($jalan) data-segar @endif>
    <i><x-ico :n="$jalan ? 'semula' : ($gagal ? 'amaran' : ($ok ? 'ok' : 'turun'))" s="28" /></i>
    <div>@if ($jalan)<h2>{{ __('Making your file') }}</h2><p>{{ __('This page updates by itself. You can keep working.') }}</p><progress max="{{ $langkah }}" value="{{ max(0, $jalan->step - 1) }}" aria-label="{{ __('Making your file') }}"></progress>
        @elseif ($gagal)<h2>{{ __('The file could not be made') }}</h2><p>{{ ExportDesk::why($gagal->error) }}@if ($ok) {{ __('The file from :d can still be downloaded.', ['d' => bila($ok->done_at)]) }}@endif</p>
        @elseif ($ok)<h2>{{ __('Your file is ready') }}</h2><p>{{ __(':s, made :d. Kept until :u.', ['s' => $ok->weight(), 'd' => bila($ok->done_at), 'u' => bila($ok->until())]) }}</p>
        @else<h2>{{ __('Take all your shop data with you') }}</h2><p>{{ __('Everything in one zip file, ready to open in Excel.') }}</p>@endif</div>
    @unless ($jalan)<div class="xe-b">
        @if ($ok)<button type="button" class="bt h" data-buka="p-turun"><x-ico n="turun" />{{ __('Download') }}</button>@endif
        <button type="button" @class(['bt', 'h' => ! $ok]) data-buka="p-buat"><x-ico :n="$ok || $gagal ? 'semula' : 'kotak'" />{{ $gagal ? __('Try again') : ($ok ? __('New file') : __('Make the file')) }}</button>
    </div>@endunless
</section>
<div class="g2 sama bk-g">
<section class="kd jadual-kd"><div class="la-h kh"><h2>{{ __('What is in the file') }}</h2></div>
    @foreach ($files as $k => [$i, $w, $t, $d])@continue($k === 'past' && ! ($kira[$k] ?? 0))
        <div class="bk-b"><i class="ikon-g k{{ $w }}"><x-ico :n="$i" s="20" /></i><div><strong>{{ $t }}</strong><small>{{ $d }}</small></div>@isset($kira[$k])<b class="xe-n">{{ number_format($kira[$k]) }}</b>@endisset</div>@endforeach
    @if ($n['photos'])<div class="bk-b"><i class="ikon-g ka"><x-ico n="foto" s="20" /></i><div><strong>{{ __('Photos') }}</strong><small>{{ $ok && ! $ok->photos && ! $jalan ? __('Not in this file. Make a new one to add them.') : __('Product photos named by SKU, and payment receipts.') }}</small></div><b class="xe-n">{{ number_format($kira['photos'] ?? 0) }}</b></div>@endif
</section>
<section class="kd"><h2>{{ __('Good to know') }}</h2>
    <div class="bk-t"><div><i class="ikon-g w-hi"><x-ico n="naik" s="21" /></i><span><strong>{{ __('Can be imported again') }}</strong><small>{{ __('The products, customers and old orders files use the same columns as the import.') }}</small></span></div>
    <div><i class="ikon-g w-ku"><x-ico n="kunci" s="21" /></i><span><strong>{{ __('What is left out') }}</strong><small>{{ __('Passwords, connection keys, messages sent to buyers and the activity log.') }}</small></span></div>
    <div><i class="ikon-g w-kl"><x-ico n="jam" s="21" /></i><span><strong>{{ trans_choice('Deleted after :n day|Deleted after :n days', ExportDesk::DAYS, ['n' => ExportDesk::DAYS]) }}</strong><small>{{ __('It holds customer details, so it is not kept for long.') }}</small></span></div></div>
    @if ($ok && ! $jalan)<button type="button" class="bt" data-buka="p-buang"><x-ico n="silang" />{{ __('Delete it now') }}</button>@endif
</section>
</div>
@unless ($jalan)<x-panel id="p-buat" :title="__('Make the file')"><form method="post" action="{{ route('export') }}">@csrf
    <p>{{ __('It is made in the background, so you can keep working. A big shop can take a few minutes.') }}@if ($ok) {{ __('The file you have now is replaced.') }}@endif</p>
    @if ($n['photos'])<label class="suis xe-s"><input type="checkbox" role="switch" name="photos" value="1" checked><span>{{ __('Include photos') }}<small>{{ trans_choice(':n photo. The file is smaller without it.|:n photos. The file is smaller without them.', $n['photos'], ['n' => number_format($n['photos'])]) }}</small></span></label>@endif
    <div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="silang" />{{ __('Close') }}</button><button class="bt h"><x-ico n="kotak" />{{ __('Make the file') }}</button></div></form></x-panel>@endunless
@if ($ok && ! $jalan)<x-panel id="p-turun" :title="__('Download all data')"><form method="post" action="{{ route('export.download', $ok) }}" data-fail>@csrf
    <p>{{ __('It holds your customers\' names, phone numbers and addresses. Keep it somewhere only you can open.') }}</p><x-password name="current" :label="__('Current password')" />
    <div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="silang" />{{ __('Close') }}</button><button class="bt h"><x-ico n="turun" />{{ __('Download') }}</button></div></form></x-panel>
<x-panel id="p-buang" :title="__('Delete this file?')"><form method="post" action="{{ route('export.destroy', $ok) }}">@csrf @method('delete')
    <p>{{ __('Only the zip file is deleted. Your shop data stays as it is, and you can make a new file any time.') }}</p>
    <div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="kiri" />{{ __('Keep it') }}</button><button class="bt h"><x-ico n="silang" />{{ __('Delete') }}</button></div></form></x-panel>@endif
</x-layout>
