<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu order daripada sistem lama. Untuk rujukan sahaja: ia tak boleh diproses, dan tak dikira dalam stok atau duit. */
class PastOrder extends Model
{
    use BelongsToTeam;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['placed_at' => 'datetime', 'items' => 'json:unicode'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return array{0:string,1:string} nama dan warna status */
    public function stage(): array
    {
        return ['done' => [__('Completed'), 'o-done'], 'cancelled' => [__('Cancelled'), 'o-cancelled'], 'returned' => [__('Returned'), 'o-returned']][$this->status];
    }

    public function channelName(): string
    {
        return config("orderia.channels.$this->channel.name") ?? (string) $this->channel;
    }

    /** Isi order dalam satu ayat pendek. */
    public function what(int $max = 3): string
    {
        $s = implode(', ', array_map(fn ($i) => "{$i['qty']} x {$i['name']}", array_slice($this->items, 0, $max)));

        return count($this->items) > $max ? $s.' '.__('and :n more', ['n' => count($this->items) - $max]) : $s;
    }

    public function scopeSearch(Builder $q, string $s): void
    {
        $s = trim($s);
        if ($s === '') {
            return;
        }
        $n = telefon($s);
        $q->where(fn ($w) => $w->whereLike('ref', '%'.ltrim($s, '#').'%')->orWhereLike('name', "%$s%")->orWhereLike('tracking', "$s%")->orWhereLike('items', "%$s%")
            ->when(strlen($n) > 6, fn ($p) => $p->orWhereLike('phone', "%$n%")));
    }
}
