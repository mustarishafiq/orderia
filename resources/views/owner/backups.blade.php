@php
    use App\Support\BackupDesk;
    $jalan = $list->contains('status', 'running');
    [$apa, $yang] = $bad ?? [null, null];
    $kepala = ['failed' => __('The last backup failed'), 'late' => $last ? __('No new backup since :d', ['d' => bila($last->done_at)]) : __('No backup has been made yet'), 'copy' => __('The copy outside this server failed')];
    $kata = ['failed' => $yang ? BackupDesk::why($yang->error) : '', 'late' => __('The scheduler may not be running on the server. Check its cron job.'), 'copy' => __('The backup on this server is fine. Check the storage settings in the .env file.')];
@endphp
<x-layout :title="__('Subscriptions')" at="owner">
<x-pemilik-tab t="owner.backups" />
<section @class(['kd', 'bk-a', 'bk-m' => $apa && ! $jalan]) @if ($jalan) data-segar @endif>
    <i><x-ico :n="$jalan ? 'semula' : ($apa || ! $last ? 'amaran' : 'perisai')" s="28" /></i>
    <div>@if ($jalan)<h2>{{ __('Making a backup now') }}</h2><p>{{ __('This page updates by itself. You can keep working.') }}</p>
        @elseif ($apa)<h2>{{ $kepala[$apa] }}</h2><p>{{ $kata[$apa] }}</p>
        @elseif ($last)<h2>{{ __('Everything is backed up') }}</h2><p>{{ __('Last done :d, with :n orders and :f photos.', ['d' => bila($last->done_at), 'n' => number_format($last->orders), 'f' => number_format($last->photos)]) }}</p>
        @else<h2>{{ __('No backup has been made yet') }}</h2><p>{{ __('The first one runs tonight, or make one now.') }}</p>@endif</div>
    @unless ($jalan)<form method="post" action="{{ route('owner.backups') }}">@csrf<button class="bt h"><x-ico n="kotak" />{{ __('Back up now') }}</button></form>@endunless
</section>
<div class="g2 sama bk-g">
<section class="kd jadual-kd"><div class="la-h kh"><h2>{{ __('Backups') }}</h2></div>
    @forelse ($list as $b)
    @php($ada = $b->status === 'ok' && $b->here())
    <div class="bk-b"><i class="ikon-g {{ ['ok' => 'w-hi', 'failed' => 'w-me', 'running' => 'w-ku'][$b->status] }}"><x-ico :n="['ok' => 'ok', 'failed' => 'amaran', 'running' => 'jam'][$b->status]" s="19" /></i>
        <div><strong>{{ bila($b->created_at) }}</strong><small>@if ($b->status === 'ok')@unless ($b->here()){{ $b->copied_at ? __('Only in the other place') : __('Not on this server') }}, @endunless{{ $b->weight() }}, {{ trans_choice('1 order|:n orders', $b->orders, ['n' => number_format($b->orders)]) }}@if ($b->user), {{ __('by :n', ['n' => $b->user->name]) }}@endif
        @elseif ($b->status === 'failed'){{ BackupDesk::why($b->error) }}@else{{ __('Running') }}@endif</small></div>
        @if ($b->copy_error)<span class="st s-out">{{ __('Copy failed') }}</span>@endif
        @if ($ada)<button type="button" class="bt" data-buka="p-b{{ $b->id }}" aria-label="{{ __('Download the backup from :d', ['d' => bila($b->created_at)]) }}"><x-ico n="turun" /><span>{{ __('Download') }}</span></button>@endif</div>
    @empty<div class="kosong besar"><x-ico n="kotak" s="40" /><strong>{{ __('No backups yet') }}</strong><p>{{ __('They show up here once made.') }}</p></div>@endforelse
</section>
<div class="gl">
<section class="kd"><h2>{{ __('Where they are kept') }}</h2>
    <div class="bk-t"><div><i class="ikon-g w-hi"><x-ico n="skrin" s="21" /></i><span><strong>{{ __('This server') }}</strong><small>{{ __('Every day at 3 am. Kept for :d days, then one a week for :w weeks.', ['d' => $c['days'], 'w' => $c['weeks']]) }}</small></span></div>
    <div><i class="ikon-g {{ $away ? 'w-hi' : 'w-ku' }}"><x-ico n="gudang" s="21" /></i><span><strong>{{ __('Another place') }}</strong><small>{{ $away ? __('Each backup is also sent to :b.', ['b' => config('filesystems.disks.offsite.bucket')]) : __('Not set up. If this server dies, the backups are lost with it.') }}</small></span></div>
    <div><i class="ikon-g {{ $c['password'] ? 'w-hi' : 'w-ku' }}"><x-ico n="kunci" s="21" /></i><span><strong>{{ __('Password on the file') }}</strong><small>{{ $c['password'] ? __('New backups cannot be opened without it.') : __('Not set. Anyone who gets the file can read customer details.') }}</small></span></div></div>
    @if (! $away || ! $c['password'])<button type="button" class="bt" data-buka="p-cara"><x-ico n="tetapan" />{{ __('How to set it up') }}</button>@endif
</section>
<section class="kd"><h2>{{ __('Putting a backup back') }}</h2><p class="kelabu">{{ __('This is done on the server, so nobody can do it by accident. The current data is moved aside, not deleted.') }}</p>
    <div class="salin-m bk-k"><input readonly value="php artisan orderia:restore" aria-label="{{ __('Command') }}"><button type="button" data-salin="php artisan orderia:restore" title="{{ __('Copy') }}"><x-ico n="salin" /><span class="sr">{{ __('Copy') }}</span></button></div>
    <p class="nota-kos"><x-ico n="kunci" s="18" /><span>{{ __('Keep a copy of APP_KEY from the .env file somewhere safe. Connections and two-step login cannot be read without it.') }}</span></p></section>
</div>
</div>
@foreach ($list as $b)@if ($b->status === 'ok' && $b->here())
<x-panel id="p-b{{ $b->id }}" :title="__('Download this backup')"><form method="post" action="{{ route('owner.backup', $b) }}" data-fail>@csrf<p>{{ bila($b->created_at) }}, {{ $b->weight() }}. {{ __('It holds the data of every shop, including customers. Keep it somewhere only you can open.') }}</p><x-password name="current" :id="'b'.$b->id" :label="__('Current password')" /><div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="silang" />{{ __('Close') }}</button><button class="bt h"><x-ico n="turun" />{{ __('Download') }}</button></div></form></x-panel>
@endif @endforeach
@if (! $away || ! $c['password'])<x-panel id="p-cara" :title="__('How to set it up')">
    <p>{{ __('Add these lines to the .env file on the server. Any S3-compatible storage works, such as Cloudflare R2, Backblaze B2 or Amazon S3.') }}</p>
    <pre class="bk-e">@unless ($away)BACKUP_S3_BUCKET=
BACKUP_S3_KEY=
BACKUP_S3_SECRET=
BACKUP_S3_ENDPOINT=
BACKUP_S3_REGION=auto
@endunless
@unless ($c['password'])BACKUP_PASSWORD=
@endunless</pre>
    <p>{{ __('Write the backup password down somewhere else too. Without it the files cannot be opened.') }}</p>
    <div class="panel-bawah"><button type="button" class="bt h" data-tutup><x-ico n="ok" />{{ __('Got it') }}</button></div></x-panel>@endif
</x-layout>
