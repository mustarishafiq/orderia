<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use App\Support\ExportDesk;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Number;

/** Satu zip yang mengandungi semua data satu kedai. Disimpan beberapa hari sahaja, sebab ada maklumat pelanggan. */
class Export extends Model
{
    use BelongsToTeam;

    protected $guarded = ['id'];

    protected $attributes = ['status' => 'running', 'photos' => true, 'step' => 0];

    protected function casts(): array
    {
        return ['photos' => 'boolean', 'counts' => 'array', 'done_at' => 'datetime'];
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function path(): string
    {
        return Storage::disk('local')->path(ExportDesk::DIR.'/'.$this->file);
    }

    public function until(): ?Carbon
    {
        return $this->done_at?->copy()->addDays(ExportDesk::DAYS);
    }

    /** Boleh dimuat turun sekarang. */
    public function here(): bool
    {
        return $this->status === 'ok' && $this->file && $this->until()?->isFuture() && is_file($this->path());
    }

    public function weight(): string
    {
        return Number::fileSize((int) $this->size, $this->size >= 1048576 ? 1 : 0);
    }

    public function drop(): void
    {
        $this->file && Storage::disk('local')->delete(ExportDesk::DIR.'/'.$this->file);
        $this->delete();
    }
}
