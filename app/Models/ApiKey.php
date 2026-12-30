<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** Kunci untuk sistem luar. Hanya cap kunci disimpan, jadi kunci penuh nampak sekali sahaja. */
class ApiKey extends Model
{
    use BelongsToTeam;

    public const START = 'ord_';

    /** Paling banyak untuk satu kedai. */
    public const MAX = 20;

    protected $guarded = ['id'];

    protected $hidden = ['hash'];

    protected static function booted(): void
    {
        // Sistem luar yang dah tak dibenarkan masuk tak patut terus menerima berita.
        self::deleted(fn (self $k) => Hook::where('api_key_id', $k->id)->get()->each->delete());
    }

    protected function casts(): array
    {
        return ['write' => 'boolean', 'used_at' => 'datetime'];
    }

    /** @return array{0:self,1:string} rekod dan kunci penuh */
    public static function issue(User $u, string $name, bool $write): array
    {
        $key = self::START.Str::random(40);

        return [self::create(['user_id' => $u->id, 'name' => $name, 'tail' => substr($key, -4), 'hash' => hash('sha256', $key), 'write' => $write]), $key];
    }

    public static function match(?string $key): ?self
    {
        return $key && str_starts_with($key, self::START) ? self::withoutGlobalScope('team')->where('hash', hash('sha256', $key))->first() : null;
    }
}
