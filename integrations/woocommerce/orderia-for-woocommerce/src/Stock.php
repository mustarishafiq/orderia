<?php

namespace Orderia\Woo;

defined('ABSPATH') || exit;

/** Stok dari Orderia ke WooCommerce. Orderia yang mengira, sebab ia juga nampak jualan di marketplace dan kaunter. */
final class Stock
{
    /** @var array<string,int>|null */
    private static $held = null;

    public static function hooks(): void
    {
        add_action('orderia_stock', [self::class, 'page'], 10, 4);
    }

    /** @param int $from 0 bermaksud semua produk */
    public static function start(int $from = 0): void
    {
        if (! $from) {
            as_unschedule_all_actions('orderia_stock', null, GROUP);
            Store::set(['sync_text' => 'run']);
        }
        as_enqueue_async_action('orderia_stock', [$from, 1, time(), 0], GROUP);
    }

    public static function page($from, $page, $began, $try = 0): void
    {
        global $wpdb;
        if (! Link::on()) {
            return;
        }
        $r = Api::call('GET', '/products?'.Link::query((int) $from, (int) $page));
        Link::health($r);
        if (! $r['ok']) {
            if ($r['again'] && $try < 4) {
                as_schedule_single_action(time() + 60 * ($try + 1), 'orderia_stock', [$from, $page, $began, $try + 1], GROUP);
            } elseif (! $from) {
                Store::set(['sync_text' => $r['error']]);
            }

            return;
        }
        self::apply($r['data'], (int) $began);
        if ($r['next']) {
            as_enqueue_async_action('orderia_stock', [$from, $r['next'], $began, 0], GROUP);
        } elseif (! $from) {
            $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}orderia_products WHERE seen < %d", $began));
            Store::set(
                [
                    'synced' => time(),
                    'sync_text' => '',
                ]
            );
        }
    }

    public static function apply(array $products, int $seen = 0): void
    {
        global $wpdb;
        self::$held = null;
        foreach ($products as $x) {
            $sku = Orders::sku((string) $x['sku']);
            if ($sku === '') {
                continue;
            }
            $wpdb->query($wpdb->prepare("INSERT INTO {$wpdb->prefix}orderia_products (sku, seen) VALUES (%s, %d) ON DUPLICATE KEY UPDATE seen = VALUES(seen)", $sku, $seen ? $seen : time()));
            if (! Store::get('stock')) {
                continue;
            }
            $id = wc_get_product_id_by_sku($sku);
            $p = $id ? wc_get_product($id) : null;
            if (! $p || $p->is_type(['variable', 'grouped', 'external'])) {
                continue;
            }
            $n = max(0, (int) $x['available'] - (self::held()[$sku] ?? 0));
            if ($p->get_manage_stock() !== true) {
                $p->set_manage_stock(true);
                $p->set_stock_quantity($n);
                $p->save();
            } elseif ((int) $p->get_stock_quantity() !== $n) {
                wc_update_product_stock($p, $n);
            }
        }
    }

    /** Unit dalam order yang Orderia belum terima. Tanpa ni, stok yang dah dijual di sini nampak ada semula. @return array<string,int> */
    private static function held(): array
    {
        if (self::$held !== null) {
            return self::$held;
        }
        self::$held = [];
        foreach (Store::waiting() as $id) {
            $o = wc_get_order($id);
            if (! $o || ! $o->has_status(['processing', 'on-hold'])) {
                continue;
            }
            foreach ($o->get_items() as $i) {
                $p = $i->get_product();
                $sku = Orders::sku($p ? (string) $p->get_sku() : '');
                if ($sku !== '') {
                    self::$held[$sku] = (self::$held[$sku] ?? 0) + (int) $i->get_quantity();
                }
            }
        }

        return self::$held;
    }

    /** Produk yang dijual di sini tapi Orderia tak kenal SKU-nya. Order dengan produk ni tak akan lepas. @return array{0:int,1:int[],2:int} bilangan, contoh, dan jumlah produk */
    public static function unknown(int $limit = 10): array
    {
        global $wpdb;
        $from = "FROM {$wpdb->wc_product_meta_lookup} l
			JOIN {$wpdb->posts} p ON p.ID = l.product_id AND p.post_status IN ('publish','private') AND p.post_type IN ('product','product_variation')
			LEFT JOIN {$wpdb->posts} dad ON dad.ID = p.post_parent AND p.post_type = 'product_variation'
			LEFT JOIN {$wpdb->prefix}orderia_products o ON o.sku = l.sku AND l.sku <> ''
			WHERE l.virtual = 0
			AND (p.post_type = 'product' OR dad.post_status IN ('publish','private'))
			AND NOT EXISTS (SELECT 1 FROM {$wpdb->term_relationships} r JOIN {$wpdb->term_taxonomy} t ON t.term_taxonomy_id = r.term_taxonomy_id AND t.taxonomy = 'product_type'
				JOIN {$wpdb->terms} n ON n.term_id = t.term_id AND n.slug IN ('variable','grouped','external') WHERE r.object_id = p.ID)";
        $no = ' AND o.sku IS NULL';

        return [
            (int) $wpdb->get_var("SELECT COUNT(*) $from $no"),
            array_map('intval', $wpdb->get_col($wpdb->prepare("SELECT l.product_id $from $no ORDER BY l.total_sales DESC, l.product_id DESC LIMIT %d", $limit))),
            (int) $wpdb->get_var("SELECT COUNT(*) $from"),
        ];
    }
}
