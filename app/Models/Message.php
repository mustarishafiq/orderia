<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu mesej kepada pembeli, melalui WhatsApp atau email. */
class Message extends Model
{
    use BelongsToTeam;

    public const CHANNELS = ['wa' => ['name' => 'WhatsApp', 'icon' => 'wa'], 'mail' => ['name' => 'Email', 'icon' => 'mel']];

    /** Susunan status, supaya berita Meta yang tiba tak ikut giliran tak mengundurkannya. */
    public const RANK = ['queued' => 0, 'sending' => 0, 'sent' => 1, 'delivered' => 2, 'read' => 3];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['data' => 'array', 'next_at' => 'datetime', 'demo' => 'boolean'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return array{0:string,1:string} teks dan warna */
    public function stage(): array
    {
        return match ($this->status) {
            'read' => [__('Read'), 's-ok'],
            'delivered' => [__('Arrived'), 's-ok'],
            'sent' => [$this->demo ? __('Trial only') : __('Sent'), $this->demo ? 's-low' : 'o-new'],
            'failed' => [__('Not sent'), 's-out'],
            default => [__('Waiting'), 's-low'],
        };
    }

    public function address(): string
    {
        return $this->channel === 'wa' ? nomborTelefon($this->to) : $this->to;
    }
}
