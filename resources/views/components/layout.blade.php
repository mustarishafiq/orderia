@props(['title', 'at' => null, 'back' => null, 'tab' => null])
@php
    $me = auth()->user();
    // Ejen luar dapat menu sendiri, dan angka kedai tak dikira langsung untuk dia.
    $ejen = Gate::check('agent');
    $loceng = $ejen ? null : \App\Support\Bell::of(request());
    $kira = $loceng?->nums;
    [$bil, $pulang, $lambat, $lepas, $xhantar, $invois, $bayaran, $lewat] = $ejen ? [[], 0, 0, 0, 0, 0, null, 0] : [$kira['orders'], $kira['returns'], $kira['cod'], $kira['loose'], $kira['unsent'], $kira['invoice']['n'] ?? 0, $kira['stuck'], $kira['purchases']];
    $gudang = Gate::check('stock') && \App\Models\Warehouse::open()->count() > 1;
    $jalan = $gudang ? \App\Models\Transfer::where('status', 'sent')->count() : 0;
    $komisen = Gate::check('admin') || (Gate::check('sales') && \App\Models\Seller::mine($me));
    $chat = $kira['chats'] ?? null;
    $tab ??= request('tab', 'new');
    $sub = ['new' => [__('New orders'), 'a'], 'processing' => [__('Processing'), 'b'], 'ready' => [__('Waiting pickup'), 'c'], 'shipped' => [__('Shipped'), 'g'], 'hold' => [__('Needs attention'), 'e'], 'all' => [__('All orders'), 'f']];
@endphp
<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head><x-head :title="$title" /></head>
<body class="app">
<a class="langkau" href="#isi">{{ __('Skip to content') }}</a>
<nav class="sisi" id="menu" aria-label="{{ __('Main menu') }}">
    <a class="jenama" href="{{ route('home') }}"><img src="{{ asset('img/logo.svg') }}" alt="{{ config('app.name') }}" class="penuh"><img src="{{ asset('img/logo-tanda.svg') }}" alt="" class="kecil"></a>
    <a href="{{ route('home') }}" @if ($at === 'home') aria-current="page" @endif><x-ico n="utama" /><span>{{ __('Dashboard') }}</span></a>
    @if ($ejen)
    <a href="{{ route('my.orders') }}" @if ($at === 'orders') aria-current="page" @endif><x-ico n="order" /><span>{{ __('My orders') }}</span></a>
    <a href="{{ route('my.products') }}" @if ($at === 'products') aria-current="page" @endif><x-ico n="kotak" /><span>{{ __('Products') }}</span></a>
    <a href="{{ route('commission') }}" @if ($at === 'commission') aria-current="page" @endif><x-ico n="komisen" /><span>{{ __('My commission') }}</span></a>
    @else
    <p>{{ __('Sales') }}</p>
    <a href="{{ route('orders') }}" @class(['induk' => $at === 'orders'])><x-ico n="order" /><span>{{ __('Orders') }}</span></a>
    <div class="anak">
        @foreach ($sub as $k => [$n, $w])
        <a href="{{ route('orders', ['tab' => $k]) }}" @if ($at === 'orders' && $tab === $k) aria-current="page" @endif><span>{{ $n }}</span><em class="k{{ $w }}">{{ number_format($bil[$k]) }}</em></a>
        @endforeach
    </div>
    @if ($chat !== null)<a href="{{ route('chats') }}" @if ($at === 'chats') aria-current="page" @endif><x-ico n="chat" /><span>{{ __('Buyer chats') }}</span>@if ($chat)<em class="kb" data-bil-chat title="{{ __('Waiting for an answer') }}">{{ number_format($chat) }}</em>@endif</a>@endif
    @can('sales')<a href="{{ route('counter') }}" @if ($at === 'counter') aria-current="page" @endif><x-ico n="kaunter" /><span>{{ __('Counter') }}</span></a>@endcan
    @can('sales')<a href="{{ route('promotions') }}" @if ($at === 'promotions') aria-current="page" @endif><x-ico n="tag" /><span>{{ __('Promotions') }}</span></a>
    <a href="{{ route('points') }}" @if ($at === 'points') aria-current="page" @endif><x-ico n="ganjar" /><span>{{ __('Reward points') }}</span></a>@endcan
    @can('admin')<a href="{{ route('shopfront') }}" @if ($at === 'shopfront') aria-current="page" @endif><x-ico n="beg" /><span>{{ __('Online shop') }}</span></a>@endcan
    @if (($kira['baskets'] ?? null) !== null)<a href="{{ route('baskets') }}" @if ($at === 'baskets') aria-current="page" @endif><x-ico n="jam" /><span>{{ __('Unfinished carts') }}</span>@if ($kira['baskets'])<em class="kb" title="{{ __('To remind') }}">{{ number_format($kira['baskets']) }}</em>@endif</a>@endif
    @if (($kira['waits'] ?? null) !== null)<a href="{{ route('waits') }}" @if ($at === 'waits') aria-current="page" @endif><x-ico n="loceng" /><span>{{ __('Waiting for stock') }}</span>@if ($kira['waits'])<em class="kb" title="{{ __('To tell') }}">{{ number_format($kira['waits']) }}</em>@endif</a>@endif
    @if (($kira['reviews'] ?? null) !== null)<a href="{{ route('reviews') }}" @if ($at === 'reviews') aria-current="page" @endif><x-ico n="bintang" /><span>{{ __('Reviews') }}</span>@if ($kira['reviews'])<em class="kb" title="{{ __('To check') }}">{{ number_format($kira['reviews']) }}</em>@endif</a>@endif
    @can('stock')<a href="{{ route('pack') }}" @if ($at === 'pack') aria-current="page" @endif><x-ico n="imbas" /><span>{{ __('Pick and pack') }}</span></a>@endcan
    <a href="{{ route('returns') }}" @if ($at === 'returns') aria-current="page" @endif><x-ico n="pulang" /><span>{{ __('Returns') }}</span>@if ($pulang)<em class="kb">{{ number_format($pulang) }}</em>@endif</a>
    @can('sales')
    <a href="{{ route('cod') }}" @if ($at === 'cod') aria-current="page" @endif><x-ico n="duit" /><span>{{ __('COD money') }}</span>@if ($lambat)<em class="ke" title="{{ __('Late') }}">{{ number_format($lambat) }}</em>@endif</a>
    @if ($bayaran !== null)<a href="{{ route('payments') }}" @if ($at === 'payments') aria-current="page" @endif><x-ico n="kad" /><span>{{ __('Online payments') }}</span>@if ($bayaran)<em class="ke" title="{{ __('Needs a look') }}">{{ number_format($bayaran) }}</em>@endif</a>@endif
    <a href="{{ route('einvoices') }}" @if ($at === 'einvoices') aria-current="page" @endif><x-ico n="invois" /><span>{{ __('e-Invoice') }}</span>@if ($invois)<em class="kb">{{ number_format($invois) }}</em>@endif</a>
    @if ($komisen)<a href="{{ route('commission') }}" @if ($at === 'commission') aria-current="page" @endif><x-ico n="komisen" /><span>{{ __('Commission') }}</span></a>@endif
    <a href="{{ route('customers') }}" @if ($at === 'customers') aria-current="page" @endif><x-ico n="orang" /><span>{{ __('Customers') }}</span></a>
    <a href="{{ route('messages') }}" @if ($at === 'messages') aria-current="page" @endif><x-ico n="hantar" /><span>{{ __('Messages') }}</span>@if ($xhantar)<em class="ke" title="{{ __('Not sent') }}">{{ number_format($xhantar) }}</em>@endif</a>
    <a href="{{ route('reports') }}" @if ($at === 'reports') aria-current="page" @endif><x-ico n="laporan" /><span>{{ __('Reports') }}</span></a>
    @endcan
    <p>{{ __('Goods') }}</p>
    <a href="{{ route('products') }}" @if ($at === 'products') aria-current="page" @endif><x-ico n="kotak" /><span>{{ __('Products') }}</span></a>
    <a href="{{ route('stock') }}" @if ($at === 'stock') aria-current="page" @endif><x-ico n="stok" /><span>{{ __('Stock') }}</span></a>
    @if ($gudang)<a href="{{ route('warehouses') }}" @if ($at === 'warehouses') aria-current="page" @endif><x-ico n="gudang" /><span>{{ __('Warehouses') }}</span>@if ($jalan)<em class="kb" title="{{ __('On the way') }}">{{ number_format($jalan) }}</em>@endif</a>@endif
    @can('stock')<a href="{{ route('purchases') }}" @if ($at === 'purchases') aria-current="page" @endif><x-ico n="troli" /><span>{{ __('Purchases') }}</span>@if ($lewat)<em class="ke" title="{{ __('Late') }}">{{ number_format($lewat) }}</em>@endif</a>@endcan
    @can('admin')
    <a href="{{ route('market') }}" @if ($at === 'market') aria-current="page" @endif><x-ico n="kedai" /><span>{{ __('Marketplace') }}</span>@if ($lepas)<em class="kb">{{ number_format($lepas) }}</em>@endif</a>
    <p>{{ __('System') }}</p>
    <a href="{{ route('settings') }}" @if ($at === 'settings') aria-current="page" @endif><x-ico n="tetapan" /><span>{{ __('Settings') }}</span></a>
    <a href="{{ route('activity') }}" @if ($at === 'activity') aria-current="page" @endif><x-ico n="sejarah" /><span>{{ __('Activity log') }}</span></a>
    @endcan
    @can('operator')<a href="{{ route('owner') }}" @if ($at === 'owner') aria-current="page" @endif><x-ico n="mahkota" /><span>{{ __('Subscriptions') }}</span></a>@endcan
    @endif
</nav>
<button class="tabir" data-menu aria-label="{{ __('Close menu') }}" tabindex="-1"></button>
<div class="badan">
    <header class="atas">
        @if ($back)<a class="bulat" href="{{ $back }}" aria-label="{{ __('Back') }}"><x-ico n="kiri" /></a>@elseif ($ejen)<img class="ham tj-l" src="{{ asset('img/logo-tanda.svg') }}" alt="" width="34" height="34">@else<button class="bulat ham" data-menu aria-label="{{ __('Menu') }}" aria-controls="menu" aria-expanded="false"><x-ico n="menu" /></button>@endif
        <h1>{{ $title }}</h1>
        @if ($ejen && $at !== 'create')<a class="bt h baru" href="{{ route('my.create') }}"><x-ico n="tambah" />{{ __('New order') }}</a>@endif
        @if (! in_array($at, ['create', 'counter'], true) && Gate::check('sales'))<a class="bt h baru" href="{{ route('orders.create') }}"><x-ico n="tambah" />{{ __('Manual order') }}</a>@endif
        @if ($loceng)<x-loceng :b="$loceng" />@endif
        <a class="saya" href="{{ route('account') }}" aria-label="{{ __('My account') }}" @if ($at === 'account') aria-current="page" @endif><x-muka :u="$me" /><span><strong>{{ $me->name }}</strong><small>{{ $me->team->name }}</small></span></a>
    </header>
    <main id="isi"><x-langganan :at="$at" /><x-mesej /><x-panduan-siap :at="$at" />{{ $slot }}</main>
</div>
<nav class="dok" aria-label="{{ __('Tabs') }}">
    <a href="{{ route('home') }}" @if ($at === 'home') aria-current="page" @endif><x-ico n="utama" s="22" />{{ __('Home') }}</a>
    @if ($ejen)
    <a href="{{ route('my.orders') }}" @if ($at === 'orders') aria-current="page" @endif><x-ico n="order" s="22" />{{ __('Orders') }}</a>
    <a href="{{ route('my.create') }}" @if ($at === 'create') aria-current="page" @endif><x-ico n="tambah" s="22" />{{ __('New') }}</a>
    <a href="{{ route('my.products') }}" @if ($at === 'products') aria-current="page" @endif><x-ico n="kotak" s="22" />{{ __('Products') }}</a>
    <a href="{{ route('commission') }}" @if ($at === 'commission') aria-current="page" @endif><x-ico n="komisen" s="22" />{{ __('Commission') }}</a>
    @else
    <a href="{{ route('orders') }}" @if ($at === 'orders') aria-current="page" @endif><x-ico n="order" s="22" />{{ __('Orders') }}</a>
    @can('sales')<a href="{{ route('orders.create') }}" @if ($at === 'create') aria-current="page" @endif><x-ico n="tambah" s="22" />{{ __('New') }}</a>@else<a href="{{ route('pack') }}" @if ($at === 'pack') aria-current="page" @endif><x-ico n="imbas" s="22" />{{ __('Pack') }}</a>@endcan
    <a href="{{ route('stock') }}" @if ($at === 'stock') aria-current="page" @endif><x-ico n="stok" s="22" />{{ __('Stock') }}</a>
    <button type="button" data-menu aria-controls="menu"><x-ico n="menu" s="22" />{{ __('Menu') }}</button>
    @endif
</nav>
@if ($loceng)<x-loceng-panel :b="$loceng" />@endif
</body>
</html>
