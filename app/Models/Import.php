<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use App\Support\ImportDesk;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/** Satu fail Excel yang dimuat naik. Isi fail disimpan sekejap sahaja, sebab ada maklumat pelanggan. */
class Import extends Model
{
    use BelongsToTeam;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['map' => 'array', 'opts' => 'array', 'done_at' => 'datetime', 'undone_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function path(): string
    {
        return "imports/$this->id.json";
    }

    /** @return array{head:array<int,string>,rows:array<int,array<int,string>>,why?:array<int,string>}|null kunci rows ialah nombor baris dalam Excel */
    public function sheet(): ?array
    {
        return json_decode((string) Storage::disk('local')->get($this->path()), true);
    }

    public function keep(array $sheet): void
    {
        Storage::disk('local')->put($this->path(), json_encode($sheet, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
    }

    public function drop(): void
    {
        Storage::disk('local')->delete($this->path());
    }

    /** Buang draf selepas sehari dan isi fail selepas seminggu, untuk semua syarikat. */
    public static function tidy(): void
    {
        static::withoutGlobalScopes()->where('status', '!=', 'done')->where('updated_at', '<', now()->subDay())->get()->each(function (Import $i) {
            $i->drop();
            $i->delete();
        });
        static::withoutGlobalScopes()->where('status', 'done')->whereBetween('done_at', [now()->subDays(30), now()->subWeek()])->get()->each->drop();
    }

    public function hasProblems(): bool
    {
        return $this->bad > 0 && Storage::disk('local')->exists($this->path());
    }

    /** Data daripada sistem lama boleh ditarik balik, sebab ia tak menyentuh stok atau duit. */
    public function canUndo(): bool
    {
        return $this->status === 'done' && ! $this->undone_at && $this->added > 0 && in_array($this->kind, ImportDesk::MOVES, true);
    }

    /** @return array{0:string,1:string} ikon dan warna */
    public function mark(): array
    {
        return ['orders' => ['order', 'a'], 'products' => ['kotak', 'c'], 'customers' => ['orang', 'b'], 'past' => ['sejarah', 'a']][$this->kind];
    }

    public static function kinds(): array
    {
        return ['orders' => __('Orders'), 'products' => __('Products'), 'customers' => __('Customers'), 'past' => __('Old orders')];
    }
}
