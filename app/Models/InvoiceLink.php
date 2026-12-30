<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Model;

/** Butiran cukai kedai dan akaun MyInvois sendiri. */
class InvoiceLink extends Model
{
    use BelongsToTeam;

    public const FIELDS = ['name', 'tin', 'id_type', 'id_no', 'sst', 'msic', 'activity', 'address', 'postcode', 'city', 'state', 'phone', 'email'];

    protected $table = 'einvoice_links';

    protected $guarded = ['id'];

    protected $hidden = ['client_id', 'client_secret'];

    protected $attributes = ['id_type' => 'BRN', 'msic' => '47912', 'auto' => true, 'ask' => false, 'ask_auto' => false, 'next_number' => 1];

    protected function casts(): array
    {
        return ['client_id' => 'encrypted', 'client_secret' => 'encrypted', 'auto' => 'boolean', 'ask' => 'boolean', 'ask_auto' => 'boolean', 'since' => 'date', 'checked_at' => 'datetime', 'broken_at' => 'datetime'];
    }

    public static function mine(): ?self
    {
        return self::first();
    }

    /** Sambungan yang dah boleh digunakan. */
    public static function live(): ?self
    {
        return self::whereNotNull('mode')->first();
    }

    /** Semua butiran wajib penjual dah diisi. */
    public function ready(): bool
    {
        return ! array_filter(array_diff(self::FIELDS, ['sst', 'email']), fn ($k) => blank($this->$k));
    }

    public function modeName(): string
    {
        return ['demo' => __('Trial mode'), 'sandbox' => __('LHDN test system'), 'production' => __('Connected')][$this->mode] ?? __('Not connected');
    }
}
