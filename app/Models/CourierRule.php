<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Model;

/** Satu peraturan pilih courier, contohnya Sabah dan Sarawak guna Pos Laju. */
class CourierRule extends Model
{
    use BelongsToTeam;

    public const MAX = 50;

    public const EAST = ['Labuan', 'Sabah', 'Sarawak'];

    protected $guarded = ['id'];

    protected $attributes = ['active' => true];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'states' => 'array', 'pays' => 'array', 'channels' => 'array'];
    }

    /** @param array{state:?string,pay:string,channel:string,grams:int,total:int} $x */
    public function fits(array $x): bool
    {
        foreach (['states' => 'state', 'pays' => 'pay', 'channels' => 'channel'] as $k => $v) {
            if ($this->$k && ! in_array($x[$v], $this->$k, true)) {
                return false;
            }
        }
        foreach (['grams', 'total'] as $k) {
            if ($x[$k] < ($this->{"min_$k"} ?? 0) || $x[$k] > ($this->{"max_$k"} ?? PHP_INT_MAX)) {
                return false;
            }
        }

        return true;
    }

    /** Syarat dalam ayat pendek. @return array<int,array{0:string,1:string}> ikon dan teks */
    public function says(): array
    {
        $out = [];
        $this->states && $out[] = ['pin', self::places($this->states)];
        $kg = fn (int $g) => rtrim(rtrim(number_format($g / 1000, 2), '0'), '.').' kg';
        $band = fn (?int $a, ?int $b, callable $f) => $a !== null && $b !== null ? __(':a to :b', ['a' => $f($a), 'b' => $f($b)]) : ($a !== null ? __('From :a', ['a' => $f($a)]) : ($b !== null ? __('Up to :b', ['b' => $f($b)]) : null));
        ($t = $band($this->min_grams, $this->max_grams, $kg)) && $out[] = ['kotak', $t];
        ($t = $band($this->min_total, $this->max_total, rm(...))) && $out[] = ['duit', $t];
        $this->pays && $out[] = ['bank', implode(', ', array_intersect_key(Order::payNames(), array_flip($this->pays)))];
        $this->channels && $out[] = ['kedai', implode(', ', array_map(fn ($k) => config("orderia.channels.$k.name"), $this->channels))];

        return $out;
    }

    public function text(): string
    {
        return implode(', ', array_column($this->says(), 1)) ?: __('Every order');
    }

    private static function places(array $s): string
    {
        $west = array_values(array_diff(config('orderia.states'), self::EAST));
        sort($s);
        $named = $s === self::EAST ? __('Sabah, Sarawak and Labuan') : ($s === $west ? __('Peninsular Malaysia') : null);

        return $named ?? implode(', ', count($s) > 4 ? [...array_slice($s, 0, 3), __(':n more states', ['n' => count($s) - 3])] : $s);
    }
}
