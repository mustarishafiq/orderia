@php
    $asas = url('/api/v1');
    $cuba = "curl $asas/shop \\\n  -H \"Authorization: Bearer ord_...\"";
    $json = fn ($x) => json_encode($x, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $contoh = ['reference' => 'WEB-1001', 'name' => 'Siti Aminah', 'phone' => '012-345 6789', 'address' => 'No 8, Jalan Mawar', 'postcode' => '43000', 'city' => 'Kajang', 'state' => 'Selangor', 'payment' => 'paid', 'shipping' => 8, 'items' => [['sku' => 'TUDUNG-BAWAL', 'quantity' => 2, 'price' => 39.9]]];
    $order = ['number' => 1042, 'reference' => 'WEB-1001', 'status' => 'new', 'attention' => null, 'channel' => 'website', 'customer' => ['name' => 'Siti Aminah', 'phone' => '60123456789', 'email' => null], 'address' => ['line' => 'No 8, Jalan Mawar', 'postcode' => '43000', 'city' => 'Kajang', 'state' => 'Selangor'],
        'items' => [['sku' => 'TUDUNG-BAWAL', 'name' => 'Tudung Bawal', 'variant' => 'Pink', 'quantity' => 2, 'price' => 39.9]], 'subtotal' => 79.8, 'shipping' => 8, 'discount' => 0, 'total' => 87.8, 'payment' => 'paid', 'paid_at' => '2027-01-05T10:24:00+08:00', 'courier' => 'jt', 'courier_name' => 'J&T Express', 'tracking' => null, 'created_at' => '2027-01-05T10:24:00+08:00'];
    $jalan = [
        ['GET', '/shop', __('Shop name, couriers and what the key can do. Good for a first test.')],
        ['GET', '/products', __('Products on sale with price and stock. Filter with search or updated_since.')],
        ['GET', '/products/{sku}', __('One product.')],
        ['PUT', '/stock/{sku}', __('Set the units on the shelf. Send quantity, and warehouse if you have more than one.')],
        ['GET', '/orders', __('Newest first. Filter with status, reference, channel, created_since or updated_since. Add from_api=1 for only the orders that came in here.')],
        ['POST', '/orders', __('Send in a new order.')],
        ['GET', '/orders/{number}', __('One order.')],
        ['POST', '/orders/{number}/paid', __('Mark an order as paid.')],
        ['POST', '/orders/{number}/cancel', __('Cancel an order that has not left the shop. You can send a reason.')],
        ['PUT', '/webhook', __('Let your system add its own webhook. Send url and events. The answer has the secret, and deleting the key deletes the webhook.')],
        ['DELETE', '/webhook', __('Remove the webhook made with this key.')],
    ];
    $medan = [
        ['reference', false, __('Your own order number. Sending the same one again returns the first order instead of making another.')],
        ['name, phone', true, __('Buyer name and phone number.')],
        ['items', true, __('Up to 100 products, each with sku and quantity. Add price if the buyer paid a different price from the one in Orderia.')],
        ['payment', true, __('paid, cod or bank. A bank order waits until it is marked as paid.')],
        ['address, postcode, city, state', false, __('An order without these waits for your staff to complete it.')],
        ['shipping, discount', false, __('What the buyer was charged and given off. Without shipping, the shop\'s own fee is used.')],
        ['courier', false, __('A code from /shop, or auto to let the shop\'s rules choose. Auto is used if you leave it out.')],
        ['email, note, notify, channel', false, __('Set notify to false if the buyer should get no messages from Orderia.')],
    ];
    $kod = [['401', __('The key is missing, wrong or deleted.')], ['402', __('The shop\'s plan has ended. Reading still works.')], ['403', __('The key can only read, or the shop is paused.')], ['404', __('No such product or order.')], ['422', __('Something in the request is wrong. The errors field says which part.')], ['429', __('Too many requests. The limit is 120 a minute for each key.')]];
    $php = <<<'PHP'
    $body = file_get_contents('php://input');
    parse_str(strtr($_SERVER['HTTP_ORDERIA_SIGNATURE'] ?? '', ',', '&'), $s);
    $good = hash_hmac('sha256', ($s['t'] ?? '').'.'.$body, 'whsec_...');

    if (! hash_equals($good, $s['v1'] ?? '') || abs(time() - (int) ($s['t'] ?? 0)) > 300) {
        http_response_code(400);
        exit;
    }

    $event = json_decode($body, true);
    http_response_code(200);
    PHP;
    $js = <<<'JS'
    // body is the raw request text, before JSON.parse
    import { createHmac, timingSafeEqual } from 'node:crypto';

    export function fromOrderia(body, header, secret) {
      const { t, v1 = '' } = Object.fromEntries(header.split(',').map((p) => p.split('=')));
      const good = createHmac('sha256', secret).update(`${t}.${body}`).digest('hex');

      return v1.length === good.length
        && timingSafeEqual(Buffer.from(v1), Buffer.from(good))
        && Math.abs(Date.now() / 1000 - t) < 300;
    }
    JS;
@endphp
<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head><x-head :title="__('API guide')" /><meta name="description" content="{{ __('Send orders to Orderia from your own website.') }}"></head>
<body class="hz dv-d">
<header class="hz-a"><a href="{{ route('docs') }}"><img src="{{ asset('img/logo.svg') }}" alt="{{ config('app.name') }}" height="34"></a><x-lang /><a class="bt" href="{{ route('developer') }}"><x-ico n="kunci" /><span>{{ __('Get a key') }}</span></a></header>
<main>
<section class="dv-h"><h1>{{ __('Send orders to Orderia from your own website') }}</h1><p>{{ __('This guide is for the person who builds the website. Everything is JSON over HTTPS, and amounts are in ringgit.') }}</p><div class="salin-m"><input readonly value="{{ $asas }}" aria-label="{{ __('API address') }}"><button type="button" data-salin="{{ $asas }}" title="{{ __('Copy') }}"><x-ico n="salin" /><span class="sr">{{ __('Copy') }}</span></button></div></section>
<div class="dv-l">
<nav aria-label="{{ __('In this guide') }}">@foreach (['start' => __('Start here'), 'order' => __('Send an order'), 'all' => __('Everything you can call'), 'webhooks' => __('Hear what happens'), 'check' => __('Check the sender'), 'errors' => __('When it fails')] as $k => $n)<a href="#{{ $k }}">{{ $n }}</a>@endforeach</nav>
<div>
<section id="woo" class="kd dv-o"><i class="ikon-g kc"><x-ico n="troli" s="22" /></i><div><h2>{{ __('Using WooCommerce?') }}</h2><p>{{ __('Install this plugin in WordPress and paste one key. No code needed.') }}</p></div><a class="bt" href="{{ route('docs.woo') }}"><x-ico n="turun" />{{ __('Download plugin') }}</a></section>
<section id="start"><h2>{{ __('Start here') }}</h2>
    <p>{{ __('The shop admin makes a key under Settings, API and webhooks. Send it with every request. Keep it on your server and never put it in a page that visitors can open.') }}</p>
    <x-kod-api :label="__('Try it')" :text="$cuba" />
    <p>{{ __('Lists come in pages of 50. Ask for the page number in next_page until it is null. Error messages are in English, or in Malay with the header Accept-Language: ms.') }}</p></section>
<section id="order"><h2>{{ __('Send an order') }}</h2>
    <p>{{ __('Send it once the buyer has checked out. Stock is reserved right away, and the order shows up in the list like any other.') }}</p>
    <x-kod-api :label="'POST '.parse_url($asas, PHP_URL_PATH).'/orders'" :text="$json($contoh)" />
    <dl class="dv-m">@foreach ($medan as [$n, $need, $d])<div><dt>{{ $n }}@if ($need)<em>{{ __('needed') }}</em>@endif</dt><dd>{{ $d }}</dd></div>@endforeach</dl>
    <x-kod-api :label="__('The answer')" :text="$json(['data' => $order])" />
    <p>{{ __('A new order answers with 201, and one that was already sent answers with 200. If there is not enough stock, the order is still taken and attention says stock.') }}</p>
    <dl class="dv-m dv-2"><div><dt>status</dt><dd>new, processing, packed, shipped, delivered, cancelled, returned</dd></div><div><dt>attention</dt><dd>address, stock, unpaid, unmatched_product</dd></div></dl></section>
<section id="all"><h2>{{ __('Everything you can call') }}</h2>
    <ul class="dv-c">@foreach ($jalan as [$m, $u, $d])<li><b class="m-{{ strtolower($m) }}">{{ $m }}</b><div><code>{{ $u }}</code><span>{{ $d }}</span></div></li>@endforeach</ul></section>
<section id="webhooks"><h2>{{ __('Hear what happens') }}</h2>
    <p>{{ __('Add a webhook in the same settings page, and Orderia sends a POST to your address when something changes. Answer with any 2xx code within 10 seconds.') }}</p>
    <ul class="dv-v">@foreach ($events as $k => [$i, $n, $d])<li><x-ico :n="$i" s="18" /><div><code>{{ $k }}</code><span>{{ $n }}. {{ $d }}.</span></div></li>@endforeach</ul>
    <x-kod-api :label="__('What you receive')" :text="$json(['id' => '5f0c2f0e-6a0e-4b57-9a6d-3f0b8c1f7a21', 'event' => 'order.shipped', 'created_at' => '2027-01-06T16:02:11+08:00', 'shop' => 'Kedai Nadia', 'data' => ['number' => 1042, 'reference' => 'WEB-1001', 'status' => 'shipped', 'tracking' => 'JT630012345678', '...' => '...']])" />
    <p>{{ __('data has the same fields as the API. Without an answer, Orderia tries 6 more times over about 20 hours. The same event can arrive twice or out of order, so remember the id and trust the status.') }}</p></section>
<section id="check"><h2>{{ __('Check the sender') }}</h2>
    <p>{{ __('Anyone can send to your address, so check the Orderia-Signature header with the secret from the webhook settings before you trust an event.') }}</p>
    <x-kod-api label="PHP" :text="$php" /><x-kod-api label="Node.js" :text="$js" /></section>
<section id="errors"><h2>{{ __('When it fails') }}</h2>
    <dl class="dv-m dv-2">@foreach ($kod as [$n, $d])<div><dt>{{ $n }}</dt><dd>{{ $d }}</dd></div>@endforeach</dl>
    <x-kod-api :label="__('Example')" :text="$json(['message' => 'There is no product on sale with SKU BAJU-1.', 'errors' => ['items.0.sku' => ['There is no product on sale with SKU BAJU-1.']]])" /></section>
</div></div>
</main>
<footer class="hz-k"><img src="{{ asset('img/logo.svg') }}" alt="{{ config('app.name') }}" height="24"></footer>
</body>
</html>
