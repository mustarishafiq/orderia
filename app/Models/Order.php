<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use App\Support\TillDesk;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Order extends Model
{
    use BelongsToTeam;

    /** Langkah seterusnya bagi setiap status. */
    public const NEXT = ['new' => 'processing', 'processing' => 'ready', 'ready' => 'shipped', 'shipped' => 'done'];

    public const STAMP = ['processing' => 'processed_at', 'ready' => 'packed_at', 'shipped' => 'shipped_at', 'done' => 'done_at', 'cancelled' => 'cancelled_at'];

    /** Status yang tak dikira sebagai jualan. */
    public const VOID = ['cancelled', 'returned'];

    public const PAY = ['cod', 'bank', 'online', 'paid'];

    /** Duit mesti masuk sebelum order diproses. */
    public const OWES = ['bank', 'online'];

    protected $guarded = ['id'];

    protected $attributes = ['status' => 'new', 'stock_held' => false];

    protected function casts(): array
    {
        return ['stock_held' => 'boolean', 'notify' => 'boolean', 'courier_auto' => 'boolean', 'from_shop' => 'boolean'] + array_fill_keys(['paid_at', 'proof_at', 'printed_at', 'returned_at', 'ship_by', 'arranged_at', ...array_values(self::STAMP)], 'datetime');
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /** Potongan satu baris satu sebab: kod, kemudian diskaun yang ditaip. @return array<int,array{0:string,1:int}> */
    public function cuts(?string $lang = null): array
    {
        return array_values(array_filter([[__('Code :c', ['c' => $this->coupon], $lang), $this->coupon_off], [__('Discount', [], $lang), $this->discount - $this->coupon_off]], fn ($x) => $x[1] > 0));
    }

    public function events(): HasMany
    {
        return $this->hasMany(OrderEvent::class)->orderByDesc('id');
    }

    public function shipments(): HasMany
    {
        return $this->hasMany(Shipment::class)->orderByDesc('id');
    }

    /** Mesej WhatsApp dan email kepada pembeli. */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class)->chaperone('order')->orderByDesc('id');
    }

    public function pickList(): BelongsTo
    {
        return $this->belongsTo(PickList::class);
    }

    /** Gudang yang menghantar order ni. Kosong selagi stoknya belum ditempah, kecuali kalau dah dipilih. */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /** Ejen atau staf yang bawa jualan ni. */
    public function seller(): BelongsTo
    {
        return $this->belongsTo(Seller::class);
    }

    /** Komisen semasa. Order batal dan order yang balik semua tiada komisen. */
    public function commissionNow(): int
    {
        return in_array($this->status, self::VOID, true) ? 0 : (int) $this->commission;
    }

    public function commissionDue(): int
    {
        return $this->commissionNow() - (int) $this->commission_paid;
    }

    /** Kedai marketplace asal order ni. */
    public function shop(): BelongsTo
    {
        return $this->belongsTo(MarketShop::class, 'market_shop_id');
    }

    /** Sebelah Shopify, untuk order yang datang dari kedai Shopify. */
    public function store(): HasOne
    {
        return $this->hasOne(StoreOrder::class);
    }

    public function fromMarket(): bool
    {
        return $this->ext !== null;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(TillShift::class, 'till_shift_id');
    }

    /** Dijual di kaunter: tiada parcel, courier atau alamat. */
    public function atCounter(): bool
    {
        return $this->pay_by !== null;
    }

    /** Cara bayar yang sebenar untuk jualan kaunter. */
    public function payName(): string
    {
        return $this->pay_by ? TillDesk::payNames()[$this->pay_by] : self::payNames()[$this->pay];
    }

    /** Baki yang diberi kepada pelanggan. */
    public function change(): int
    {
        return $this->tendered === null ? 0 : $this->tendered - $this->due();
    }

    /** Yang pelanggan betul-betul bayar di kaunter, selepas tunai dibundarkan. */
    public function due(): int
    {
        return $this->total + $this->rounding;
    }

    /** Tanda pada resit yang membuktikan pemegangnya memang pembeli, sebab pelanggan kaunter mungkin tiada nombor telefon. */
    public function slip(): string
    {
        return substr(hash_hmac('sha256', "resit|$this->id|$this->number", config('app.key')), 0, 12);
    }

    /** Pembeli masih perlu tunjuk resit pindahan bank. */
    public function wantsProof(): bool
    {
        return $this->pay === 'bank' && ! $this->paid_at && $this->status === 'new' && ! $this->fromMarket();
    }

    /** Marketplace sembunyikan sebahagian nombor pembeli. */
    public function canCall(): bool
    {
        return (bool) preg_match('/^\d{8,15}$/', $this->phone);
    }

    public function wantsCancel(): bool
    {
        return $this->ext_status === 'IN_CANCEL' && $this->isOpen();
    }

    /** Boleh diatur penghantarannya di marketplace sekarang. */
    public function scopeToArrange(Builder $q): void
    {
        $q->whereNotNull('ext')->whereIn('ext_status', ['READY_TO_SHIP', 'RETRY_SHIP'])->whereIn('status', ['new', 'processing', 'ready'])->whereNull('hold');
    }

    /** Label rasmi courier dah boleh dicetak. */
    public function hasLabel(): bool
    {
        return $this->fromMarket() ? $this->arranged_at && $this->tracking && $this->isOpen() : (bool) ($this->shipment?->label_url && $this->shipment->awb);
    }

    /** @return array{0:string,1:string} keadaan penghantaran marketplace dan warnanya */
    public function marketStage(): array
    {
        return match (true) {
            $this->wantsCancel() => [__('Buyer wants to cancel'), 's-out'],
            ! $this->isOpen() => $this->ext_status === 'TO_RETURN' ? [__('Buyer asked for a return'), 's-low'] : ['', ''],
            $this->ext_status === 'UNPAID' => [__('Buyer has not paid'), 's-low'],
            $this->ext_status === 'ON_HOLD' => [__('Buyer can still cancel'), 's-low'],
            $this->arranged_at === null => [__('Not arranged yet'), 's-low'],
            default => $this->tracking ? [__('Shipment arranged'), 's-ok'] : [__('Waiting for tracking'), 's-low'],
        };
    }

    /** Tempahan courier yang masih berjalan. */
    public function shipment(): HasOne
    {
        return $this->hasOne(Shipment::class)->where('live', 1);
    }

    public function returns(): HasMany
    {
        return $this->hasMany(OrderReturn::class)->orderByDesc('id');
    }

    /** Bil di Billplz atau CHIP, yang terbaru dulu. */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderByDesc('id');
    }

    public function payout(): BelongsTo
    {
        return $this->belongsTo(CodPayout::class, 'cod_payout_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public static function statusNames(): array
    {
        return ['new' => __('New orders'), 'processing' => __('Processing'), 'ready' => __('Waiting pickup'), 'shipped' => __('Shipped'), 'done' => __('Delivered'), 'returned' => __('Returned'), 'cancelled' => __('Cancelled')];
    }

    public static function holdNames(): array
    {
        return ['address' => __('Incomplete address'), 'stock' => __('Not enough stock'), 'unpaid' => __('Payment not confirmed'), 'link' => __('Product not matched')];
    }

    public static function shipNames(): array
    {
        return ['none' => __('Courier not booked'), 'booked' => __('Courier booked'), 'wait' => __('Waiting for tracking')];
    }

    public static function payNames(): array
    {
        return ['cod' => __('COD'), 'bank' => __('Bank transfer'), 'online' => __('Online payment'), 'paid' => __('Paid')];
    }

    public function statusName(): string
    {
        return $this->status === 'new' ? __('New') : self::statusNames()[$this->status];
    }

    public function isOpen(): bool
    {
        return in_array($this->status, ['new', 'processing', 'ready'], true);
    }

    /** Alamat pengirim. Gudang utama guna alamat kedai, yang lain guna alamat sendiri. */
    public function sender(Team $t): string
    {
        return $this->warehouse?->rank && $this->warehouse->address ? $this->warehouse->fullAddress() : (string) $t->address;
    }

    /** Gudang boleh ditukar selagi barangnya belum diambil dan courier belum dipanggil. */
    public function canRehome(): bool
    {
        return in_array($this->status, ['new', 'processing'], true) && ! $this->pick_list_id && ! $this->arranged_at && ! $this->shipment;
    }

    public function canReturn(): bool
    {
        return in_array($this->status, ['shipped', 'done'], true);
    }

    public function channelInfo(): array
    {
        return config("orderia.channels.{$this->channel}");
    }

    public function courierInfo(): array
    {
        return config("orderia.couriers.{$this->courier}");
    }

    public function place(): string
    {
        return $this->atCounter() ? nomborTelefon($this->phone) : ($this->city ?: ($this->state ?: __('No city yet')));
    }

    public function fullAddress(): string
    {
        // Alamat marketplace dah lengkap dengan poskod dan negeri.
        if ($this->fromMarket() && $this->address) {
            return $this->address;
        }

        return implode(', ', array_filter([$this->address, trim("$this->postcode $this->city"), $this->state]));
    }

    /** Tab dalam senarai: status biasa, 'hold' untuk semua masalah, atau 'all'. */
    public function scopeTab(Builder $q, string $tab, ?string $hold = null): void
    {
        match (true) {
            $tab === 'all' => null,
            $tab === 'hold' && $hold === 'cancel' => $q->asking(),
            $tab === 'hold' && $hold === 'store' => $q->stuck(),
            $tab === 'hold' && ! $hold => $q->where(fn ($w) => $w->where(fn ($x) => $x->where('status', 'new')->whereNotNull('hold'))->orWhere(fn ($x) => $x->asking())->orWhere(fn ($x) => $x->stuck())),
            $tab === 'hold' => $q->where('status', 'new')->where('hold', $hold),
            $tab === 'new' => $q->where('status', 'new')->whereNull('hold'),
            default => $q->where('status', $tab),
        };
    }

    /** Pembeli minta batal dan penjual belum jawab. */
    public function scopeAsking(Builder $q): void
    {
        $q->where('ext_status', 'IN_CANCEL')->whereIn('status', ['new', 'processing', 'ready']);
    }

    /** Orderia dan Shopify tak sepadan, dan orang perlu tengok. */
    public function scopeStuck(Builder $q): void
    {
        $q->whereIn('orders.id', StoreOrder::whereNotNull('problem')->select('order_id'));
    }

    public function scopeFilter(Builder $q, array $f): void
    {
        foreach (['channel', 'courier', 'pay'] as $k) {
            empty($f[$k]) || $q->where($k, $f[$k]);
        }
        empty($f['seller']) || $q->where('seller_id', $f['seller']);
        empty($f['warehouse']) || $q->where('warehouse_id', $f['warehouse']);
        match ($f['ship'] ?? null) {
            'none' => $q->whereDoesntHave('shipment')->whereNull('arranged_at'),
            'booked' => $q->where(fn ($w) => $w->whereHas('shipment', fn ($s) => $s->whereNotNull('awb'))->orWhere(fn ($x) => $x->whereNotNull('arranged_at')->whereNotNull('tracking'))),
            'wait' => $q->where(fn ($w) => $w->whereHas('shipment', fn ($s) => $s->whereNull('awb'))->orWhere(fn ($x) => $x->whereNotNull('arranged_at')->whereNull('tracking'))),
            default => null,
        };
        $s = trim((string) ($f['search'] ?? ''));
        if ($s === '') {
            return;
        }
        if (preg_match('/^#?(\d{1,9})$/', $s, $m)) {
            $q->where(fn ($w) => $w->where('number', (int) $m[1])->orWhereLike('phone', "%{$m[1]}%")->orWhere('tracking', $m[1])->orWhere('token', 'api:'.$s)->orWhereIn('orders.id', StoreOrder::whereIn('name', [$m[1], "#$m[1]"])->select('order_id')));

            return;
        }
        $n = telefon($s);
        $q->where(fn ($w) => $w->whereLike('name', "%$s%")->orWhereLike('tracking', "%$s%")->orWhereLike('ext', "$s%")->orWhere('token', 'api:'.$s)->orWhereIn('orders.id', StoreOrder::where('name', $s)->select('order_id'))
            ->when(strlen($n) > 6, fn ($p) => $p->orWhereLike('phone', "%$n%"))
            ->orWhereHas('items', fn ($i) => $i->whereLike('name', "%$s%")->orWhereLike('sku', "%$s%")));
    }
}
