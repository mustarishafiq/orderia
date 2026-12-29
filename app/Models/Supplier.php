<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Supplier extends Model
{
    use BelongsToTeam;

    protected $guarded = ['id'];

    protected $attributes = ['active' => true, 'lead_days' => 7];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'lead_days' => 'integer'];
    }

    public function purchases(): HasMany
    {
        return $this->hasMany(Purchase::class);
    }

    public function scopeSearch(Builder $q, ?string $s): void
    {
        $s = trim((string) $s);
        $s === '' || $q->where(fn ($w) => $w->whereLike('name', "%$s%")->orWhereLike('contact', "%$s%")->orWhereLike('phone', "%$s%"));
    }
}
