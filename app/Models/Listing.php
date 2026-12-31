<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu iklan, atau satu variasi iklan, di marketplace. */
class Listing extends Model
{
    use BelongsToTeam;

    protected $guarded = ['id'];

    protected $attributes = ['live' => true, 'model_id' => 0];

    protected function casts(): array
    {
        return ['live' => 'boolean'];
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(MarketShop::class, 'market_shop_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** Bilangan yang patut ditawarkan di marketplace. */
    public function target(): int
    {
        $w = $this->shop->warehouse_id;

        return max(0, $w ? $this->product->freeAt($w) : $this->product->free());
    }

    /** Iklan yang masih dijual di kedai yang masih disambung, dan yang dah tiada tapi ordernya masih menunggu dipadan. */
    public function scopeShown(Builder $q): void
    {
        $q->whereHas('shop', fn ($s) => $s->open())->where(fn ($w) => $w->where('live', true)->orWhere(fn ($x) => $x->whereNull('listings.product_id')
            ->whereIn('listings.id', OrderItem::whereNull('order_items.product_id')->whereHas('order', fn ($o) => $o->where('status', 'new')->where('hold', 'link'))->select('listing_id'))));
    }

    /** Stok Orderia berbeza dengan stok terakhir di marketplace. */
    public function scopeStale(Builder $q): void
    {
        $free = '(case when on_hand > reserved then on_hand - reserved else 0 end)';
        // Bundle bergantung pada isi di setiap gudang, jadi ia dikira satu-satu.
        $sets = self::where('live', true)->whereHas('product', fn ($p) => $p->where('bundle', true))->with(['shop', 'product.parts.stocks'])->get()->filter(fn ($l) => $l->target() !== $l->stock)->modelKeys();
        $q->where('live', true)->where(fn ($w) => $w->whereIn('listings.id', $sets)
            ->orWhere(fn ($a) => $a->whereHas('shop', fn ($s) => $s->whereNull('warehouse_id'))->whereHas('product', fn ($p) => $p->where('bundle', false)->whereRaw("$free != listings.stock")))
            // Kedai yang guna satu gudang sahaja hanya menawarkan stok gudang tu.
            ->orWhere(fn ($a) => $a->whereHas('shop', fn ($s) => $s->whereNotNull('warehouse_id'))->whereHas('product', fn ($p) => $p->where('bundle', false))
                ->whereRaw("coalesce((select $free from stocks where stocks.product_id = listings.product_id and stocks.warehouse_id = (select warehouse_id from market_shops where market_shops.id = listings.market_shop_id)), 0) != listings.stock")));
    }
}
