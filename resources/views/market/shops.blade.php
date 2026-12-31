@php
    use App\Support\Market\Client;
    $bad = $shops->filter(fn ($s) => $s->broken_at || $s->error || $s->ending());
@endphp
<x-layout :title="__('Marketplace')" at="market">
@if ($shops->isEmpty())
<section class="kd pilih-k"><div><h2>{{ __('Connect your first shop') }}</h2><p class="kelabu">{{ __('Orders, stock and labels from every marketplace in one place.') }}</p></div>
    <div class="mk3">@foreach (Client::ALL as $k => $api)@include('market.tambah')@endforeach</div></section>
<section class="kd"><h2>{{ __('How it works') }}</h2>
    <ol class="cara empat-c">
        <li><i><x-ico n="turun" /></i><div><strong>{{ __('Orders come in') }}</strong><span class="kelabu">{{ __('Every 5 minutes, or right away when the marketplace sends news.') }}</span></div></li>
        <li><i><x-ico n="kotak" /></i><div><strong>{{ __('Products are matched by SKU') }}</strong><span class="kelabu">{{ __('Match the rest once. Orders wait until their products are matched.') }}</span></div></li>
        <li><i><x-ico n="lori" /></i><div><strong>{{ __('Arrange and print') }}</strong><span class="kelabu">{{ __('Arrange up to 100 orders at once and print the official labels.') }}</span></div></li>
        <li><i><x-ico n="stok" /></i><div><strong>{{ __('Stock follows Orderia') }}</strong><span class="kelabu">{{ __('One count for manual orders and every shop, if you turn it on.') }}</span></div></li>
    </ol>
</section>
@else
@php
    $sum = collect($sales); $tunggu = (int) $arrange->sum(); $hari = array_keys($none['days']);
    // Satu warna satu marketplace, walaupun kedainya lebih daripada satu.
    $ikut = $shops->groupBy('market')->map(fn ($g) => ['c' => $g[0]->info(), 'rm' => $g->sum(fn ($s) => $sales[$s->id]['rm'] ?? 0), 'days' => collect($hari)->mapWithKeys(fn ($d) => [$d => $g->sum(fn ($s) => $sales[$s->id]['days'][$d] ?? 0)])])->sortByDesc('rm');
    $seh = collect($hari)->mapWithKeys(fn ($d) => [$d => $ikut->sum(fn ($m) => $m['days'][$d])]); $atas = max(1, $seh->max());
@endphp
<div class="mr">
    <section class="kd mr-j"><div><h2>{{ __('Last 7 days') }}</h2><b class="mr-b">{{ rm($sum->sum('rm')) }}</b><span class="kelabu">{{ trans_choice(':n order|:n orders', $sum->sum('n'), ['n' => number_format($sum->sum('n'))]) }}</span>
        <ul>@foreach ($ikut as $m)<li><i style="background: {{ $m['c']['color'] }}"></i>{{ $m['c']['name'] }}<b>{{ rm($m['rm']) }}</b></li>@endforeach</ul></div>
        <div class="mr-g" role="img" aria-label="{{ __('Orders each day: :x', ['x' => $seh->map(fn ($n, $d) => tarikh(\Illuminate\Support\Carbon::parse($d)).' '.$n)->implode(', ')]) }}">@foreach ($seh as $d => $n)<div title="{{ tarikh(\Illuminate\Support\Carbon::parse($d)) }}, {{ $ikut->map(fn ($m) => $m['c']['name'].': '.$m['days'][$d])->implode(', ') }}"><small>{{ $n }}</small><span style="height: {{ round($n / $atas * 100) }}%">@foreach ($ikut as $m)@if ($m['days'][$d])<i style="flex: {{ $m['days'][$d] }}; background: {{ $m['c']['color'] }}"></i>@endif @endforeach</span><em>{{ \Illuminate\Support\Carbon::parse($d)->locale(app()->getLocale())->translatedFormat('D') }}</em></div>@endforeach</div></section>
    <section @class(['kd', 'mr-a', 'ada' => $tunggu])><i><x-ico :n="$tunggu ? 'lori' : 'ok'" s="26" /></i><div><b class="mr-b">{{ number_format($tunggu) }}</b><span>{{ $tunggu ? __('Orders to arrange, from every shop') : __('No orders waiting to be arranged') }}</span></div>
        @if ($tunggu)<form method="post" action="{{ route('market.pick') }}">@csrf<input type="hidden" name="waiting" value="1"><button class="bt h"><x-ico n="lori" />{{ __('Arrange shipment') }}</button></form>@endif</section>
</div>
<section class="kd jadual-kd">
    <div class="atas-k">@include('market.atas', ['tab' => 'shops'])<button type="button" class="bt l" data-buka="p-tambah"><x-ico n="tambah" /><span>{{ __('Add shop') }}</span></button></div>
    <div class="ks th" aria-hidden="true"><span>{{ __('Shop') }}</span><span>{{ __('Last 7 days') }}</span><span>{{ __('To ship') }}</span><span>{{ __('Listings') }}</span><span>{{ __('Stock') }}</span><span></span></div>
    @foreach ($shops as $s)
    @php
        $j = $sales[$s->id] ?? $none; $top = max(1, ...array_values($j['days'])); $own = $s->own(); $mari = (int) (($own ? $send : $arrange)[$s->id] ?? 0);
        $sama = $s->live - $s->loose; $peratus = $s->live ? intdiv($sama * 100, $s->live) : 0;
        $api = Client::ALL[$s->market]; $ulang = ($s->broken_at || $s->ending()) && $api::configured();
    @endphp
    <div class="ks" style="--w: {{ $s->info()['color'] }}">
        <div class="ks-n"><x-tanda :c="$s->info()" s="46" /><div><strong>{{ $s->info()['name'] }}</strong><span class="kelabu">{{ $s->name }}</span></div></div>
        <a class="ks-j" href="{{ route('orders', ['tab' => 'all', 'channel' => $s->market]) }}"><span><b>{{ rm($j['rm']) }}</b><small>{{ trans_choice(':n order|:n orders', $j['n'], ['n' => number_format($j['n'])]) }}</small></span>
            <span class="tg" aria-hidden="true">@foreach ($j['days'] as $d => $n)<i style="height: {{ max(8, round($n / $top * 100)) }}%" @class(['nol' => ! $n]) title="{{ tarikh(\Illuminate\Support\Carbon::parse($d)) }}: {{ $n }}"></i>@endforeach</span></a>
        <a class="ks-a" href="{{ route('orders', ['tab' => 'new', 'channel' => $s->market]) }}"><b @class(['ada' => $mari])>{{ number_format($mari) }}</b><small>{{ __('To ship') }}</small></a>
        <a class="ks-i" href="{{ route('market.listings', ['shop' => $s->id] + ($s->loose ? ['show' => 'loose'] : [])) }}">@if ($s->live)<b>{{ __(':a of :b', ['a' => number_format($sama), 'b' => number_format($s->live)]) }}</b><span class="bar"><i style="width: {{ $peratus }}%"></i></span><small @class(['turun' => $s->loose])>{{ $s->loose ? trans_choice(':n not matched yet|:n not matched yet', $s->loose, ['n' => number_format($s->loose)]) : __('All matched') }}</small>@else<b class="tiada">0</b><small>{{ __('No listings yet') }}</small>@endif</a>
        <button type="button" class="ks-s" data-buka="p-stok{{ $s->id }}"><span @class(['suis-g', 'on' => $s->push_stock])></span><small @class(['turun' => $s->push_stock && $s->failed])><span class="lb">{{ __('Stock') }}: </span>{{ ! $s->push_stock ? __('Off') : ($s->failed ? trans_choice(':n listing refused|:n listings refused', $s->failed, ['n' => number_format($s->failed)]) : __('Follows Orderia')) }}</small></button>
        <button type="button" class="bt ks-u" data-buka="p-urus{{ $s->id }}" aria-label="{{ __('Manage :n', ['n' => $s->info()['name'].' '.$s->name]) }}"><x-ico n="tetapan" /><span>{{ __('Manage') }}</span></button>
        @if ($bad->contains($s) || ! $s->synced_at)
        <div class="ks-p {{ $s->broken_at ? 'teruk' : '' }}"><x-ico :n="$s->broken_at || $s->error ? 'amaran' : 'jam'" s="18" /><span>{{ $s->broken_at ? __('New orders are not coming in. Connect this shop again.') : ($s->error ?: ($s->ending() ? __('This login ends on :d. Connect again before then to keep orders coming in.', ['d' => tarikh($s->relogin_at)]) : __('The first orders and products are on their way in. Open this page again in a minute.'))) }}</span>
            @if ($ulang)<form method="post" action="{{ route('market.connect') }}">@csrf<input type="hidden" name="market" value="{{ $s->market }}"><input type="hidden" name="domain" value="{{ $s->domain }}"><button class="bt"><x-ico n="sambung" />{{ __('Connect again') }}</button></form>@endif</div>
        @endif
    </div>
    @endforeach
</section>
<x-panel id="p-tambah" :title="__('Add shop')"><p class="kelabu">{{ __('You can connect more than one shop from the same marketplace.') }}</p><div class="mk1">@foreach (Client::ALL as $k => $api)@include('market.tambah')@endforeach</div></x-panel>
@endif
@if (Client::ALL['shopify']::configured() && ! Client::ALL['shopify']::demo())
@php($mula = Client::ALL['shopify']::domain(old('domain', request()->query('shop'))) ?? old('domain'))
<x-panel id="p-kedai" :title="__('Connect Shopify')"><form method="post" action="{{ route('market.connect') }}" @if ($mula || $errors->has('domain')) data-buka-terus @endif>@csrf<input type="hidden" name="market" value="shopify">
    <label class="md">{{ __('Shop address in Shopify') }}<input name="domain" value="{{ $mula }}" autofocus required maxlength="200" inputmode="url" autocapitalize="none" autocomplete="off" spellcheck="false" placeholder="nama-kedai.myshopify.com">@error('domain')<small class="turun">{{ $message }}</small>@enderror</label>
    <p class="kelabu petua">{{ __('Shopify asks you to log in and allow Orderia, then brings you back here.') }}</p>
    <div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="kiri" />{{ __('Go back') }}</button><button class="bt h"><x-ico n="sambung" />{{ __('Connect') }}</button></div></form></x-panel>
@endif
@foreach ($shops as $s)
<x-panel :id="'p-urus'.$s->id" :title="$s->info()['name']">
    <div class="urus-a"><x-tanda :c="$s->info()" s="46" /><div><strong>{{ $s->name }}</strong><span class="kelabu">{{ $s->synced_at ? __('Updated :t', ['t' => bila($s->synced_at)]) : __('Not updated yet') }}</span><span class="st {{ $s->broken_at ? 's-out' : ($s->demo ? 's-low' : 's-ok') }}">{{ $s->broken_at ? __('Connection expired') : ($s->demo ? __('Trial mode') : __('Connected')) }}</span></div></div>
    <div class="urus">
        @if (($s->broken_at || $s->ending()) && Client::ALL[$s->market]::configured())<form method="post" action="{{ route('market.connect') }}">@csrf<input type="hidden" name="market" value="{{ $s->market }}"><input type="hidden" name="domain" value="{{ $s->domain }}"><button><i class="f1"><x-ico n="sambung" /></i><span>{{ __('Connect again') }}<small>{{ __('Log in at :m once more', ['m' => $s->info()['name']]) }}</small></span></button></form>@endif
        @if (! $s->broken_at)<form method="post" action="{{ route('market.sync', $s) }}">@csrf<button><i class="f1"><x-ico n="semula" /></i><span>{{ __('Update now') }}<small>{{ __('Fetch new orders and listings') }}</small></span></button></form>@endif
        <a href="{{ route('market.listings', ['shop' => $s->id]) }}"><i class="f2"><x-ico n="kotak" /></i><span>{{ __('Match products') }}<small @class(['turun' => $s->loose])>{{ $s->loose ? trans_choice(':n not matched yet|:n not matched yet', $s->loose, ['n' => number_format($s->loose)]) : ($s->live ? __('All matched') : __('No listings yet')) }}</small></span></a>
        <button type="button" data-buka="p-stok{{ $s->id }}"><i class="f3"><x-ico n="stok" /></i><span>{{ __('Send stock') }}<small>{{ $s->push_stock ? __('On, follows Orderia') : __('Off') }}</small></span></button>
        <button type="button" class="buang" data-buka="p-putus{{ $s->id }}"><i><x-ico n="silang" /></i><span>{{ __('Disconnect') }}<small>{{ __('Orders already here stay') }}</small></span></button>
    </div>
    @if ($s->own())<form method="post" action="{{ route('market.store', $s) }}" class="urus-g">@csrf @method('put')
        @if (count($s->places ?? []) > 1)<label class="md">{{ __('Stock goes to this Shopify location') }}<select name="place" data-hantar>@foreach ($s->places as $k => $n)<option value="{{ $k }}" @selected((string) $k === $s->place)>{{ $n }}</option>@endforeach</select></label>@endif
        <label class="md">{{ __('Who messages the buyer') }}<select name="tell" data-hantar><option value="0" @selected(! $s->tell)>{{ __('Shopify, by its own emails') }}</option><option value="1" @selected($s->tell)>{{ __('Orderia, by WhatsApp and email') }}</option></select></label></form>@endif
    @if ($gudang->isNotEmpty())<form method="post" action="{{ route('market.warehouse', $s) }}" class="urus-g">@csrf @method('put')<x-gudang :all="$gudang" :now="$s->warehouse_id" :any="__('Any warehouse with stock')" :label="__('Orders are sent from')" data-hantar /><p class="kelabu">{{ __('Stock sent to this shop follows the same choice.') }}</p></form>@endif</x-panel>
@endforeach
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
