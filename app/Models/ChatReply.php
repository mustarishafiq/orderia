<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Model;

/** Jawapan yang selalu dipakai, sekali tekan. */
class ChatReply extends Model
{
    use BelongsToTeam;

    /** Yang diisi sendiri daripada chat dan order terbaru pembeli. */
    public const FILL = '/\{(nama|name|order|tracking)\}/i';

    protected $guarded = ['id'];

    /** Yang tak diketahui dibiarkan, supaya staf nampak apa yang perlu diisi. */
    public function filled(Chat $c, ?Order $o): string
    {
        return preg_replace_callback(self::FILL, fn ($m) => match (strtolower($m[1])) {
            'nama', 'name' => $c->name,
            'order' => $c->byWa() && $o ? "#$o->number" : $o?->ext,
            default => $o?->tracking,
        } ?: $m[0], $this->text);
    }
}
