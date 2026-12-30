<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Tetapan pemilik sistem. Hanya ada satu baris. */
class Platform extends Model
{
    protected $table = 'platform';

    protected $guarded = ['id'];

    protected $hidden = ['push_keys'];

    protected function casts(): array
    {
        return ['on' => 'boolean', 'trial_days' => 'integer', 'grace_days' => 'integer', 'receipts' => 'integer', 'push_keys' => 'encrypted:array'];
    }

    public static function mine(): self
    {
        return self::firstOrFail();
    }

    public static function running(): bool
    {
        return (bool) self::value('on');
    }

    /** Yuran boleh dibayar melalui pindahan bank. */
    public function banks(): bool
    {
        return (bool) $this->bank_account;
    }

    public function title(): string
    {
        return $this->name ?: config('app.name');
    }
}
