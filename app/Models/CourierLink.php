<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Model;

/** Sambungan satu kedai dengan akaun EasyParcel sendiri. */
class CourierLink extends Model
{
    use BelongsToTeam;

    protected $guarded = ['id'];

    protected $hidden = ['access_token', 'refresh_token'];

    protected function casts(): array
    {
        return ['access_token' => 'encrypted', 'refresh_token' => 'encrypted', 'expires_at' => 'datetime', 'broken_at' => 'datetime', 'demo' => 'boolean'];
    }

    public static function works(): bool
    {
        return self::whereNull('broken_at')->exists();
    }
}
