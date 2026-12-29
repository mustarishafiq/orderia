<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CourierBatch extends Model
{
    use BelongsToTeam;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['body' => 'encrypted:array', 'pickup_on' => 'date', 'sent_at' => 'datetime'];
    }

    public function shipments(): HasMany
    {
        return $this->hasMany(Shipment::class)->orderBy('id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Tiada jawapan yang pasti: mungkin dah ditempah, mungkin belum. */
    public function unsure(): bool
    {
        return $this->status === 'unsure' || ($this->status === 'sending' && $this->updated_at->lt(now()->subMinutes(2)));
    }

    /** EasyParcel ingat kunci selama 24 jam. Lepas tu hantar semula boleh jadi tempahan kedua. */
    public function canResend(): bool
    {
        return $this->unsure() && $this->body && $this->created_at->gt(now()->subHours(22));
    }
}
