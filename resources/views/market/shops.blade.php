@php
    use App\Support\Market\Client;
@endphp
<x-layout :title="__('Marketplace')" at="market">
<section class="kd jadual-kd">@include('market.atas', ['tab' => 'shops'])
@foreach ($shops as $s)
    <div class="kedai ada-k">
        <div class="kedai-t"><x-tanda :c="$s->info()" s="48" /><div><h2>{{ $s->name }}</h2><span class="kelabu">{{ $s->info()['name'] }}@if ($s->synced_at), {{ __('updated :t', ['t' => bila($s->synced_at)]) }}@endif</span></div>
            <span class="st {{ $s->broken_at ? 's-out' : ($s->demo ? 's-low' : 's-ok') }}">{{ $s->broken_at ? __('Connection expired') : ($s->demo ? __('Trial mode') : __('Connected')) }}</span></div>
        <div class="tindak">
            @if ($s->broken_at || $s->ending())@if (Client::ALL[$s->market]::configured())<form method="post" action="{{ route('market.connect') }}">@csrf<input type="hidden" name="market" value="{{ $s->market }}"><button class="bt h"><x-ico n="sambung" />{{ __('Connect again') }}</button></form>@endif @endif
            @if (! $s->broken_at)<form method="post" action="{{ route('market.sync', $s) }}">@csrf<button class="bt"><x-ico n="semula" />{{ __('Update now') }}</button></form>@endif
            <button type="button" class="bt x" data-buka="p-putus{{ $s->id }}"><x-ico n="silang" />{{ __('Disconnect') }}</button></div>
        @if ($s->broken_at)<p class="nota-kos"><x-ico n="amaran" s="18" /><span>{{ __('New orders are not coming in. Connect this shop again.') }}</span></p>
        @elseif ($s->error)<p class="nota-kos"><x-ico n="amaran" s="18" /><span>{{ $s->error }}</span></p>
        @elseif ($s->ending())<p class="nota-kos"><x-ico n="jam" s="18" /><span>{{ __('This login ends on :d. Connect again before then to keep orders coming in.', ['d' => tarikh($s->relogin_at)]) }}</span></p>
        @elseif (! $s->synced_at)<p class="nota-kos"><x-ico n="jam" s="18" /><span>{{ __('The first orders and products are on their way in. Open this page again in a minute.') }}</span></p>@endif
        <div class="fakta">
            <a href="{{ route('orders', ['tab' => 'all', 'channel' => $s->market]) }}"><i class="f1"><x-ico n="order" /></i><span>{{ __('Orders') }}<small>{{ __('Come in by themselves') }}</small></span><x-ico n="kanan" s="17" /></a>
            <a href="{{ route('market.listings', ['shop' => $s->id] + ($s->loose ? ['show' => 'loose'] : [])) }}"><i class="f2"><x-ico n="kotak" /></i><span>{{ trans_choice(':n listing|:n listings', $s->live, ['n' => number_format($s->live)]) }}<small @class(['turun' => $s->loose])>{{ $s->loose ? trans_choice(':n not matched yet|:n not matched yet', $s->loose, ['n' => number_format($s->loose)]) : __('All matched') }}</small></span><x-ico n="kanan" s="17" /></a>
            <button type="button" data-buka="p-stok{{ $s->id }}"><i class="f3"><x-ico n="stok" /></i><span>{{ __('Send stock') }}<small @class(['turun' => $s->failed])>{{ $s->push_stock ? ($s->failed ? trans_choice(':n listing refused|:n listings refused', $s->failed, ['n' => number_format($s->failed)]) : __('On, follows Orderia')) : __('Off') }}</small></span><x-ico n="kanan" s="17" /></button>
        </div>
    </div>
@endforeach
@foreach (Client::ALL as $k => $api)
    @php [$m, $demo, $ada] = [config("orderia.channels.$k"), $api::demo(), $shops->where('market', $k)]; @endphp
    @continue($demo && $ada->contains('demo', true))
    <div class="kedai baru-k"><div class="kedai-t"><x-tanda :c="$m" s="48" /><div><h2>{{ $ada->isEmpty() ? __('Connect your :m shop', ['m' => $m['name']]) : __('Add another :m shop', ['m' => $m['name']]) }}</h2><span class="kelabu">{{ $demo ? __('Trial mode adds a sample shop with made-up orders.') : ($api::configured() ? __('You will log in at :m, then come back here.', ['m' => $m['name']]) : __('The :m app keys are not set on this server yet. See the README.', ['m' => $m['name']])) }}</span></div>
        @if ($api::configured())<form method="post" action="{{ route('market.connect') }}">@csrf<input type="hidden" name="market" value="{{ $k }}"><button class="bt {{ $shops->isEmpty() ? 'h' : 'l' }}"><x-ico n="sambung" />{{ $demo ? __('Start trial mode') : __('Connect :m', ['m' => $m['name']]) }}</button></form>@endif</div></div>
@endforeach
</section>
<section class="kd"><h2>{{ __('How it works') }}</h2>
    <ol class="cara empat-c">
        <li><i><x-ico n="turun" /></i><div><strong>{{ __('Orders come in') }}</strong><span class="kelabu">{{ __('Every 5 minutes, or right away when the marketplace sends news.') }}</span></div></li>
        <li><i><x-ico n="kotak" /></i><div><strong>{{ __('Products are matched by SKU') }}</strong><span class="kelabu">{{ __('Match the rest once. Orders wait until their products are matched.') }}</span></div></li>
        <li><i><x-ico n="lori" /></i><div><strong>{{ __('Arrange and print') }}</strong><span class="kelabu">{{ __('Arrange up to 100 orders at once and print the official labels.') }}</span></div></li>
        <li><i><x-ico n="stok" /></i><div><strong>{{ __('Stock follows Orderia') }}</strong><span class="kelabu">{{ __('One count for manual orders and every shop, if you turn it on.') }}</span></div></li>
    </ol>
</section>
@foreach ($shops as $s)
<x-panel :id="'p-stok'.$s->id" :title="$s->push_stock ? __('Stop sending stock?') : __('Send stock to :n?', ['n' => $s->name])"><form method="post" action="{{ route('market.stock', $s) }}">@csrf @method('put')
    @if ($s->push_stock)<p>{{ __('Orderia stops changing the stock at :m. The numbers there stay as they are now.', ['m' => $s->info()['name']]) }}</p>
    @else
    <p>{{ __('Orderia replaces the stock on every matched listing with what can still be sold here, and keeps it that way.') }}</p>
    <dl class="ubah-s"><div><dt>{{ __('Listings that change now') }}</dt><dd>{{ number_format($push[$s->id]['n']) }}</dd></div><div><dt>{{ __('Go to 0 and stop selling') }}</dt><dd @class(['turun' => $push[$s->id]['zero']])>{{ number_format($push[$s->id]['zero']) }}</dd></div></dl>
    @if ($push[$s->id]['zero'])<p class="nota-kos"><x-ico n="amaran" s="18" /><span>{{ __('Check the stock count in Orderia first.') }}</span></p>@endif
    <input type="hidden" name="on" value="1">
    @endif
    <div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="kiri" />{{ __('Go back') }}</button><button class="bt h"><x-ico :n="$s->push_stock ? 'silang' : 'stok'" />{{ $s->push_stock ? __('Stop sending') : __('Send stock') }}</button></div></form></x-panel>
<x-panel :id="'p-putus'.$s->id" :title="__('Disconnect :n?', ['n' => $s->name])"><form method="post" action="{{ route('market.off', $s) }}">@csrf @method('delete')
    <p>{{ __('New orders stop coming in and stock is no longer sent. Orders already here and your matches stay.') }}</p>
    <div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="kiri" />{{ __('Stay connected') }}</button><button class="bt m"><x-ico n="silang" />{{ __('Disconnect') }}</button></div></form></x-panel>
@endforeach
</x-layout>
