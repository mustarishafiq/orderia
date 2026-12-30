<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Satu bayaran langganan, dan tempoh yang dibelinya. Tempoh kedai dikira terus daripada rekod ni.
 *
 * open: menunggu bayaran. closed: diganti atau tamat. paid: duit dah masuk.
 */
class SubBill extends Model
{
    use BelongsToTeam;

    protected $guarded = ['id'];

    protected $attributes = ['status' => 'open', 'how' => 'online', 'test' => false, 'extra_days' => 0];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'months' => 'integer', 'worth' => 'integer', 'number' => 'integer', 'extra_days' => 'integer', 'test' => 'boolean'] + array_fill_keys(['paid_at', 'from_at', 'until_at', 'ended_at', 'solved_at', 'checked_at'], 'datetime');
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function link(): BelongsTo
    {
        return $this->belongsTo(BillingLink::class, 'billing_link_id');
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /** Tempoh yang masih berjalan atau akan datang. */
    public function scopeLive(Builder $q): void
    {
        $q->where('status', 'paid')->whereNotNull('until_at')->whereRaw('coalesce(ended_at, until_at) > ?', [now()->toDateTimeString()]);
    }

    /** Duit masuk yang belum memberi apa-apa tempoh. */
    public function scopeStuck(Builder $q): void
    {
        $q->where('status', 'paid')->whereNotNull('problem')->whereNull('solved_at');
    }

    public function isStuck(): bool
    {
        return $this->problem && ! $this->solved_at;
    }

    public function end(): Carbon
    {
        return $this->ended_at ?? $this->until_at;
    }

    public function receipt(): string
    {
        return 'OR-'.str_pad((string) $this->number, 6, '0', STR_PAD_LEFT);
    }

    public function length(): string
    {
        return self::span($this->months);
    }

    public static function span(int $months): string
    {
        return $months % 12 === 0 && $months ? trans_choice(':n year|:n years', intdiv($months, 12), ['n' => intdiv($months, 12)]) : trans_choice(':n month|:n months', $months, ['n' => $months]);
    }

    public function howName(): string
    {
        return ['bank' => __('Bank transfer'), 'gift' => __('Free time')][$this->how] ?? ($this->method ? Payment::methodNames()[$this->method] ?? __('Online payment') : __('Online payment'));
    }
}
