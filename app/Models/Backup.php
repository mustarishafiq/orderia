<?php

namespace App\Models;

use App\Support\BackupDesk;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu salinan seluruh sistem, bukan satu kedai sahaja. */
class Backup extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['locked' => 'boolean', 'copied_at' => 'datetime', 'done_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function path(): string
    {
        return BackupDesk::dir().'/'.$this->file;
    }

    public function here(): bool
    {
        return $this->file && is_file($this->path());
    }

    public function weight(): string
    {
        $mb = $this->size / 1048576;

        return $mb >= 1000 ? number_format($mb / 1024, 1).' GB' : ($mb >= 1 ? number_format($mb, 1).' MB' : number_format(max(1, $this->size / 1024)).' KB');
    }
}
