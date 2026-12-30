<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu berita kepada satu alamat webhook. Isinya dibina masa kali pertama dihantar, kemudian kekal sama. */
class HookSend extends Model
{
    use BelongsToTeam;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['body' => 'array', 'next_at' => 'datetime'];
    }

    public function hook(): BelongsTo
    {
        return $this->belongsTo(Hook::class);
    }

    /** "#1042" atau SKU, daripada isi yang dah dihantar. */
    public function about(): ?string
    {
        $d = $this->body['data'] ?? [];

        return isset($d['number']) ? '#'.$d['number'] : ($d['sku'] ?? null);
    }

    /** @return array{0:string,1:string} tulisan dan warna */
    public function stage(): array
    {
        return match ($this->status) {
            'sent' => [__('Received'), 'b-ok'],
            'failed' => [__('Not sent'), 's-out'],
            default => $this->attempts ? [__('Trying again'), 's-low'] : [__('Waiting'), 's-off'],
        };
    }
}
