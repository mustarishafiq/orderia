<?php

namespace Orderia\Woo;

defined('ABSPATH') || exit;

/** Order WooCommerce ke Orderia. Semuanya di latar, jadi pembeli tak pernah menunggu Orderia. */
final class Orders
{
    /** Minit sebelum cubaan seterusnya. */
    const WAIT = [1, 5, 30, 120, 360, 720];

    /** Perubahan yang datang dari Orderia tak dihantar balik kepadanya. @var bool */
    public static $quiet = false;

    public static function hooks(): void
    {
        add_action('woocommerce_order_status_changed', [self::class, 'changed'], 20, 4);
        add_action('orderia_send', [self::class, 'send'], 10, 2);
        add_action('orderia_paid', [self::class, 'paid'], 10, 2);
        add_action('orderia_cancel', [self::class, 'cancel'], 10, 2);
        add_action('woocommerce_before_trash_order', [self::class, 'gone']);
        add_action('woocommerce_before_delete_order', [self::class, 'gone']);
        add_action(
            'wp_trash_post',
            static function ($id) {
                get_post_type($id) === 'shop_order' && self::gone($id);
            }
        );
    }

    public static function changed($id, $from, $to, $order): void
    {
        if (self::$quiet || ! Link::on() || ! $order instanceof \WC_Order) {
            return;
        }
        $row = Store::order((int) $id);
        if (in_array($to, ['cancelled', 'refunded', 'failed'], true)) {
            self::gone((int) $id);

            return;
        }
        if (! in_array($to, ['processing', 'on-hold', 'completed'], true)) {
            return;
        }
        if ($row && $row->state === 'sent') {
            $row->pay === 'bank' && $to !== 'on-hold' && self::later('orderia_paid', (int) $id);

            return;
        }
        // Order lama yang baru disentuh dah pun diuruskan sebelum Orderia disambung.
        $made = $order->get_date_created();
        if (! $row && (! $made || $made->getTimestamp() < (int) Store::get('since'))) {
            return;
        }
        self::ships($order) && self::queue((int) $id);
    }

    /** Barang digital tak perlu gudang atau courier. */
    public static function ships(\WC_Order $order): bool
    {
        $need = false;
        foreach ($order->get_items() as $i) {
            $p = $i->get_product();
            $need = $need || ! $p || $p->needs_shipping();
        }

        return (bool) apply_filters('orderia_send_order', $need, $order);
    }

    public static function queue(int $id): void
    {
        Store::save(
            $id,
            [
                'state' => 'queued',
                'code' => 0,
                'error' => '',
            ]
        );
        self::later('orderia_send', $id);
    }

    /** Plugin yang dimatikan sekejap kehilangan giliran, jadi order yang tersangkut dimasukkan semula. */
    public static function rescue(): void
    {
        foreach (Store::stuck() as $id) {
            as_has_scheduled_action('orderia_send', null, GROUP.'-'.$id) || self::later('orderia_send', $id);
        }
    }

    private static function later(string $hook, int $id, int $try = 0, int $seconds = 0): void
    {
        as_unschedule_all_actions($hook, null, GROUP.'-'.$id);
        as_schedule_single_action(time() + $seconds, $hook, [$id, $try], GROUP.'-'.$id);
    }

    /** Order dibatal, gagal atau dipadam di WooCommerce. */
    public static function gone($id): void
    {
        $row = self::$quiet || ! Link::on() ? null : Store::order((int) $id);
        if (! $row) {
            return;
        }
        if ($row->state === 'sent') {
            in_array($row->status, ['cancelled', 'returned'], true) || self::later('orderia_cancel', (int) $id);
        } else {
            Store::save((int) $id, ['state' => 'skip']);
            // Permintaan yang jawapannya hilang mungkin dah jadi order di sana, jadi ia dicari dan dibatalkan juga.
            (string) $row->error !== '' && self::later('orderia_cancel', (int) $id);
        }
    }

    public static function reference(int $id): string
    {
        return 'WC-'.$id.'-'.Store::get('mark');
    }

    /** @return int 0 kalau rujukan tu bukan milik laman web ni */
    public static function id(string $ref): int
    {
        return preg_match('/^WC-(\d+)-(\w+)$/', $ref, $m) && Store::get('mark') === $m[2] ? (int) $m[1] : 0;
    }

    public static function send($id, $try = 0): void
    {
        $order = wc_get_order($id);
        $row = Store::order((int) $id);
        if (! Link::on() || ! $order || ! $row || $row->state !== 'queued') {
            return;
        }
        if (! $order->has_status(['processing', 'on-hold', 'completed'])) {
            Store::save($id, ['state' => 'skip']);

            return;
        }
        $body = self::body($order);
        if (is_string($body)) {
            self::fail($order, $body, 0);

            return;
        }
        $r = Api::call('POST', '/orders', $body);
        if (! $r['ok']) {
            if ($r['again'] && isset(self::WAIT[$try])) {
                Store::save(
                    $id,
                    [
                        'code' => $r['code'],
                        'error' => $r['error'],
                    ]
                );
                self::later('orderia_send', $id, $try + 1, self::WAIT[$try] * MINUTE_IN_SECONDS);

                return;
            }
            Link::health($r);
            self::fail($order, $r['error'], $r['code']);

            return;
        }
        Store::save(
            $id,
            [
                'state' => 'sent',
                'number' => (int) $r['data']['number'],
                'pay' => $body['payment'],
                'code' => 0,
                'error' => '',
            ]
        );
        /* translators: %d: order number in Orderia */
        $order->add_order_note(sprintf(__('Sent to Orderia as order #%d.', 'orderia-for-woocommerce'), $r['data']['number']));
        Incoming::order($r['data']);
        if (Store::get('trouble')) {
            Store::set(['trouble' => '']);
            Link::resend(Link::LOCKED);
        }
        // Status boleh berubah semasa permintaan tadi berjalan.
        $now = wc_get_order($id);
        if ($now && $body['payment'] === 'bank' && $now->has_status(['processing', 'completed'])) {
            self::later('orderia_paid', $id);
        } elseif (! $now || $now->has_status(['cancelled', 'refunded', 'failed', 'trash'])) {
            self::gone($id);
        }
    }

    private static function fail(\WC_Order $order, string $why, int $code): void
    {
        Store::save(
            $order->get_id(),
            [
                'state' => 'failed',
                'code' => $code,
                'error' => $why,
            ]
        );
        $order->add_order_note(__('Not sent to Orderia.', 'orderia-for-woocommerce').' '.$why);
        Store::log('Order '.$order->get_id().': '.$why, 'error');
    }

    public static function paid($id, $try = 0): void
    {
        self::follow('orderia_paid', (int) $id, (int) $try, '/paid', [], __('Orderia did not accept the payment.', 'orderia-for-woocommerce'));
    }

    public static function cancel($id, $try = 0): void
    {
        $row = Store::order((int) $id);
        if ($row && ! $row->number && Link::on()) {
            $r = Api::call('GET', '/orders?reference='.rawurlencode(self::reference((int) $id)));
            if ($r['again'] && isset(self::WAIT[$try])) {
                self::later('orderia_cancel', (int) $id, $try + 1, self::WAIT[$try] * MINUTE_IN_SECONDS);
            }
            if (empty($r['data'])) {
                return;
            }
            Store::save(
                (int) $id,
                [
                    'state' => 'sent',
                    'number' => (int) $r['data'][0]['number'],
                ]
            );
        }
        self::follow('orderia_cancel', (int) $id, (int) $try, '/cancel', ['reason' => 'WooCommerce'], __('Orderia could not cancel this order. Check it there.', 'orderia-for-woocommerce'));
    }

    private static function follow(string $hook, int $id, int $try, string $path, array $body, string $no): void
    {
        $row = Store::order($id);
        if (! Link::on() || ! $row || ! $row->number) {
            return;
        }
        $r = Api::call('POST', '/orders/'.(int) $row->number.$path, $body);
        if ($r['ok']) {
            $path === '/paid' && Store::save($id, ['pay' => 'paid']);
            Incoming::order($r['data']);

            return;
        }
        if ($r['again'] && isset(self::WAIT[$try])) {
            self::later($hook, $id, $try + 1, self::WAIT[$try] * MINUTE_IN_SECONDS);

            return;
        }
        Link::health($r);
        $order = wc_get_order($id);
        $order && $order->add_order_note($no.' '.$r['error']);
        Store::log('Order '.$id.' '.$path.': '.$r['error'], 'error');
    }

    /** @return array|string badan permintaan, atau sebab ia tak boleh dihantar */
    public static function body(\WC_Order $o)
    {
        if ($o->get_currency() !== 'MYR') {
            /* translators: %s: currency code */
            return sprintf(__('Orderia works in ringgit, but this order is in %s.', 'orderia-for-woocommerce'), $o->get_currency());
        }
        $items = [];
        $sum = 0;
        foreach ($o->get_items() as $i) {
            $q = (float) $i->get_quantity();
            if ($q <= 0) {
                continue;
            }
            $p = $i->get_product();
            $sku = self::sku($p ? (string) $p->get_sku() : '');
            if ($sku === '') {
                /* translators: %s: product name */
                return sprintf(__('%s has no SKU. Give it the same SKU as in Orderia, then send again.', 'orderia-for-woocommerce'), $i->get_name());
            }
            if (floor($q) !== $q) {
                /* translators: %s: product name */
                return sprintf(__('The quantity of %s is not a whole number.', 'orderia-for-woocommerce'), $i->get_name());
            }
            $items[$sku]['q'] = ($items[$sku]['q'] ?? 0) + (int) $q;
            $items[$sku]['rm'] = ($items[$sku]['rm'] ?? 0) + (float) $i->get_subtotal() + (float) $i->get_subtotal_tax();
        }
        if (! $items) {
            return __('This order has no products.', 'orderia-for-woocommerce');
        }
        $rows = [];
        foreach ($items as $sku => $x) {
            $sen = (int) round($x['rm'] * 100 / $x['q']);
            $sum += $sen * $x['q'];
            $rows[] = [
                'sku' => (string) $sku,
                'quantity' => $x['q'],
                'price' => $sen / 100,
            ];
        }
        // Kupon, caj tambahan dan pembundaran cukai dimasukkan ke diskaun atau penghantaran, supaya jumlahnya tepat sama.
        $ship = (int) round(((float) $o->get_shipping_total() + (float) $o->get_shipping_tax()) * 100);
        $gap = (int) round((float) $o->get_total() * 100) - $sum - $ship;
        $home = trim($o->get_shipping_address_1()) !== '';
        $get = static function (string $f) use ($o, $home): string {
            $v = $home ? $o->{"get_shipping_$f"}() : $o->{"get_billing_$f"}();

            return trim(html_entity_decode((string) $v, ENT_QUOTES, 'UTF-8'));
        };
        $name = trim($get('first_name').' '.$get('last_name'));
        $name = $name ? $name : ($get('company') ? $get('company') : trim($o->get_formatted_billing_full_name()));
        $line = array_filter([$get('company') === $name ? '' : $get('company'), $get('address_1'), $get('address_2')]);
        $post = $get('postcode');
        $area = $get('state');
        $land = $get('country');
        $here = $land === '' || $land === 'MY';
        if (! $here) {
            $line = array_merge($line, array_filter([$post, $area, WC()->countries->get_countries()[$land] ?? $land]));
        }
        $tel = trim((string) $o->get_shipping_phone());

        return (array) apply_filters(
            'orderia_order_body',
            array_filter(
                [
                    'reference' => self::reference($o->get_id()),
                    'name' => mb_substr($name, 0, 100),
                    'phone' => $home && $tel ? $tel : (string) $o->get_billing_phone(),
                    'email' => is_email($o->get_billing_email()) ? $o->get_billing_email() : null,
                    'address' => mb_substr(implode(', ', $line), 0, 300),
                    'postcode' => $here && preg_match('/^\d{5}$/', $post) ? $post : null,
                    'city' => mb_substr($get('city'), 0, 60),
                    'state' => $here ? $area : null,
                    'payment' => self::payment($o),
                    'shipping' => ($ship + max(0, $gap)) / 100,
                    'discount' => max(0, -$gap) / 100,
                    'note' => mb_substr(trim((string) $o->get_customer_note()), 0, 500),
                    'notify' => (bool) Store::get('notify'),
                    'items' => $rows,
                ],
                static function ($v) {
                    return $v !== null && $v !== '';
                }
            ),
            $o
        );
    }

    private static function payment(\WC_Order $o): string
    {
        if ($o->get_payment_method() === 'cod') {
            return 'cod';
        }

        return $o->has_status('on-hold') ? 'bank' : 'paid';
    }

    /** Orderia simpan SKU dalam huruf besar dengan satu jarak sahaja. */
    public static function sku(string $s): string
    {
        return mb_strtoupper(trim(preg_replace('/\s+/u', ' ', $s)));
    }
}
