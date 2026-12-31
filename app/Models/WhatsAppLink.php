<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use App\Support\Message\BuyerText;
use Illuminate\Database\Eloquent\Model;

/** Sambungan satu kedai dengan nombor WhatsApp Business sendiri. */
class WhatsAppLink extends Model
{
    use BelongsToTeam;

    protected $table = 'whatsapp_links';

    protected $guarded = ['id'];

    protected $hidden = ['token', 'secret', 'verify', 'hook'];

    protected $attributes = ['demo' => false];

    protected function casts(): array
    {
        return ['token' => 'encrypted', 'secret' => 'encrypted', 'templates' => 'array', 'demo' => 'boolean'] + array_fill_keys(['hook_at', 'checked_at', 'broken_at'], 'datetime');
    }

    public function works(): bool
    {
        return ! $this->broken_at;
    }

    /** Pembeli boleh balas ke inbox: mod cuba, atau alamat webhook dah didaftarkan di Meta. */
    public function hears(): bool
    {
        return $this->works() && ($this->demo || $this->hook_at !== null);
    }

    /** Status templat di Meta: APPROVED, PENDING, REJECTED dan lain-lain. Kosong bermaksud belum dihantar. */
    public function template(string $kind, string $lang): ?string
    {
        return $this->demo ? 'APPROVED' : ($this->templates["$kind.$lang"] ?? null);
    }

    public function approved(string $kind, string $lang): bool
    {
        return $this->template($kind, $lang) === 'APPROVED';
    }

    /** Ada templat yang belum dihantar kepada Meta. */
    public function unsent(string $lang): bool
    {
        return (bool) array_filter(BuyerText::ALL, fn ($k) => ! $this->template($k, $lang));
    }
}
