<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Stok yang dipindahkan dari satu gudang ke gudang lain. Sementara di jalan, ia tak boleh dijual. */
class Transfer extends Model
{
    use BelongsToTeam;

    protected $guarded = ['id'];

    protected $attributes = ['status' => 'sent'];

    protected function casts(): array
    {
        return ['done_at' => 'datetime'];
    }

    public function from(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'from_id');
    }

    public function to(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'to_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'receiver_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(TransferItem::class)->orderBy('id');
    }

    public function code(): string
    {
        return "TR-$this->number";
    }

    /** @return array{0:string,1:string} nama keadaan dan warnanya */
    public function stage(): array
    {
        return ['sent' => [__('On the way'), 's-low'], 'done' => [__('Arrived'), 's-ok'], 'cancelled' => [__('Cancelled'), '']][$this->status];
    }
}
