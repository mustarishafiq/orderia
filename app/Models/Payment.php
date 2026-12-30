<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu bil di Billplz atau CHIP. Satu order boleh ada beberapa bil kalau pembeli mencuba semula.
 *
 * open: menunggu pembeli. closing: perlu ditutup di sana. closed: tak boleh dibayar lagi. paid: duit dah masuk.
 */
class Payment extends Model
{
    use BelongsToTeam;

    protected $guarded = ['id'];

    protected $attributes = ['status' => 'open', 'test' => false];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'test' => 'boolean', 'paid_at' => 'datetime', 'solved_at' => 'datetime', 'checked_at' => 'datetime'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function link(): BelongsTo
    {
        return $this->belongsTo(GatewayLink::class, 'gateway_link_id');
    }

    /** Duit yang perlu dipulangkan atau disemak oleh kedai. */
    public function scopeStuck(Builder $q): void
    {
        $q->where('status', 'paid')->whereNotNull('problem')->whereNull('solved_at');
    }

    public function isStuck(): bool
    {
        return $this->problem && ! $this->solved_at;
    }

    public static function methodNames(): array
    {
        return ['fpx' => __('Online banking'), 'card' => __('Card'), 'qr' => __('DuitNow QR'), 'wallet' => __('E-wallet'), 'other' => __('Other')];
    }

    public function methodName(): string
    {
        return self::methodNames()[$this->method] ?? __('Online payment');
    }

    public const METHOD_ICONS = ['fpx' => 'bank', 'card' => 'kad', 'qr' => 'qr', 'wallet' => 'duit', 'other' => 'kad'];

    /** @return array{0:string,1:string} tajuk dan apa yang perlu dibuat */
    public function trouble(): array
    {
        return [
            'late' => [__('Paid after the order was cancelled'), __('The stock was already released. Refund the buyer.')],
            'twice' => [__('Paid twice'), __('The order was already paid. Refund this one.')],
            'amount' => [__('The amount is different'), __('The order was not confirmed. Check it with the buyer.')],
            'void' => [__('Order cancelled after it was paid'), __('Refund the buyer.')],
        ][$this->problem] ?? ['', ''];
    }
}
