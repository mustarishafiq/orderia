<?php

namespace App\Support;

use App\Models\MarketShop;
use App\Models\Order;
use App\Models\StockMove;
use App\Models\Team;

/**
 * Panduan mula untuk kedai baru: lima langkah sampai parcel pertama keluar.
 *
 * Langkah disemak terus daripada data kedai, jadi ia siap sendiri tanpa perlu ditanda.
 */
final readonly class Guide
{
    public const STEPS = ['shop', 'product', 'market', 'order', 'send'];

    /** @param array<string,bool> $done */
    private function __construct(public array $done, public bool $on, public bool $orders, public bool $fresh) {}

    public static function of(Team $t): self
    {
        $g = $t->settings['guide'] ?? [];
        $orders = Order::exists();
        // Pergerakan stok kekal walaupun barang dah habis dijual, jadi langkah yang siap tak berundur.
        $done = [
            'shop' => $t->phone && $t->address && ! empty($t->settings['couriers']),
            'product' => $orders || StockMove::exists(),
            'market' => ! empty($g['skip']) || MarketShop::open()->exists(),
            'order' => $orders,
            'send' => $orders && Order::whereIn('status', ['shipped', 'done', 'returned'])->exists(),
        ];

        // Kedai lama yang dah ada order tak perlukan panduan.
        return new self($done, $g['on'] ?? ! $orders, $orders, isset($g['on']) || ! $orders);
    }

    /** Simpan pilihan tanpa menyentuh tetapan lain. */
    public static function set(Team $t, string $k): void
    {
        $t->update(['settings' => ['guide' => [$k => $k !== 'on'] + ($t->settings['guide'] ?? [])] + ($t->settings ?? [])]);
    }

    public function count(): int
    {
        return count(array_filter($this->done));
    }

    public function finished(): bool
    {
        return $this->count() === count(self::STEPS);
    }

    /** Langkah pertama yang belum siap. */
    public function next(): ?string
    {
        return array_search(false, $this->done, true) ?: null;
    }

    public static function title(string $k): string
    {
        return ['shop' => __('Fill in your shop details'), 'product' => __('Add your products'), 'market' => __('Connect your marketplace'), 'order' => __('Get your first order in'), 'send' => __('Send the first parcel')][$k];
    }

    public static function text(string $k): string
    {
        return [
            'shop' => __('Your phone number and address are printed on every label. Tick the couriers you use and what you charge for shipping.'),
            'product' => __('Add them one by one with a photo, price and how many you have, or upload your whole list from Excel.'),
            'market' => __('Shopee, TikTok Shop, Lazada and Shopify orders come in by themselves, and stock is counted once for all of them.'),
            'order' => __('Enter an order from WhatsApp or anywhere else. Orders from a connected marketplace show up without typing.'),
            'send' => __('Open the order, print its label and pack it. Mark it as shipped when the courier takes it.'),
        ][$k];
    }

    /** Butang setiap langkah: ikon, nama, alamat. @return list<array{string,string,string}> */
    public static function go(string $k): array
    {
        return match ($k) {
            'shop' => [['ubah', __('Fill in shop details'), route('settings')]],
            'product' => [['tambah', __('Add product'), route('products').'#p-baru'], ['naik', __('Import from Excel'), route('import', ['kind' => 'products'])]],
            'market' => [['sambung', __('Connect marketplace'), route('market')]],
            'order' => [['tambah', __('Create an order'), route('orders.create')]],
            'send' => [['lori', __('Open order'), ($o = Order::whereIn('status', ['new', 'processing', 'ready'])->orderBy('id')->value('id')) ? route('orders.show', $o) : route('orders')]],
        };
    }

    public static function icon(string $k): string
    {
        return ['shop' => 'kedai', 'product' => 'kotak', 'market' => 'beg', 'order' => 'order', 'send' => 'lori'][$k];
    }
}
