<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\Request;

class PushDevice extends Model
{
    /** Cookie yang mengenal pasti peranti ni, supaya log keluar turut menghentikan notisnya. */
    public const COOKIE = 'peranti';

    protected $guarded = ['id'];

    protected $hidden = ['endpoint', 'p256dh', 'auth'];

    protected function casts(): array
    {
        return ['endpoint' => 'encrypted', 'auth' => 'encrypted', 'sent_at' => 'datetime', 'failed_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function nameFrom(Request $r): string
    {
        $ua = (string) $r->userAgent();
        $find = fn (array $list) => collect($list)->first(fn ($n, $k) => preg_match("~$k~i", $ua));
        $app = $find(['Edg' => 'Edge', 'SamsungBrowser' => 'Samsung Internet', 'OPR|Opera' => 'Opera', 'Firefox|FxiOS' => 'Firefox', 'Chrome|CriOS' => 'Chrome', 'Safari' => 'Safari']) ?? __('Browser');
        $os = $find(['iPhone' => 'iPhone', 'iPad' => 'iPad', 'Android' => 'Android', 'Windows' => 'Windows', 'Mac OS' => 'Mac', 'Linux|CrOS' => 'Linux']);

        return $os ? "$os, $app" : $app;
    }
}
