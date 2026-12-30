<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Alamat di sistem luar yang diberitahu bila order atau stok berubah. */
class Hook extends Model
{
    use BelongsToTeam;

    public const MAX = 10;

    protected $guarded = ['id'];

    protected $hidden = ['secret'];

    protected $attributes = ['active' => true];

    protected function casts(): array
    {
        return ['events' => 'array', 'secret' => 'encrypted', 'active' => 'boolean', 'sent_at' => 'datetime', 'failing_at' => 'datetime', 'broken_at' => 'datetime'];
    }

    public function sends(): HasMany
    {
        return $this->hasMany(HookSend::class);
    }

    /** Boleh menerima berita sekarang. */
    public function scopeLive(Builder $q): void
    {
        $q->where('active', true)->whereNull('broken_at');
    }

    public function host(): string
    {
        return (string) parse_url($this->url, PHP_URL_HOST);
    }

    /** @return array{0:string,1:string} tulisan dan warna */
    public function stage(): array
    {
        return match (true) {
            $this->broken_at !== null => [__('Stopped'), 's-out'],
            ! $this->active => [__('Off'), 's-off'],
            $this->failing_at !== null => [__('Trying again'), 's-low'],
            default => [__('On'), 'b-ok'],
        };
    }
}
