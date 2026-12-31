<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChatMessage extends Model
{
    use BelongsToTeam;

    protected $guarded = ['id'];

    protected $attributes = ['status' => 'sent'];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime'];
    }

    public function chat(): BelongsTo
    {
        return $this->belongsTo(Chat::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Satu baris untuk senarai chat. */
    public function brief(string $market): string
    {
        return match ($this->kind) {
            'image' => __('Photo'), 'video' => __('Video'), 'audio' => __('Voice message'), 'file' => $this->title ?: __('File'), 'place' => $this->title ?: __('Location'), 'sticker' => __('Sticker'), 'order' => __('Order :n', ['n' => $this->ref]), 'product' => __('Product card'), 'gone' => __('Message deleted'),
            default => $this->text ?: __('Message that can only be read at :m', ['m' => $market]),
        };
    }
}
