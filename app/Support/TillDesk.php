<?php

namespace App\Support;

use App\Models\Order;
use App\Models\OrderReturn;
use App\Models\Product;
use App\Models\Team;
use App\Models\TillMove;
use App\Models\TillShift;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Kaunter: syif dan duit dalam laci.
 *
 * Baris syif dikunci sebelum apa-apa yang lain, jadi tiada jualan atau tunai yang terselit masa laci sedang ditutup.
 */
class TillDesk
{
    private const KEY = 'kaunter';

    /** Cara bayar => ikon dan warna. */
    public const PAY = ['cash' => ['duit', 'a'], 'qr' => ['qr', 'c'], 'card' => ['kad', 'b'], 'transfer' => ['bank', 'd']];

    /** @return array<string,string> */
    public static function payNames(): array
    {
        return ['cash' => __('Cash'), 'qr' => __('QR payment'), 'card' => __('Card'), 'transfer' => __('Bank transfer')];
    }

    /** Syif yang staf ni sedang guna. Kalau kedai ada beberapa tempat, dia mesti pilih dulu supaya stok tak tersalah tolak. */
    public static function here(Request $r): ?TillShift
    {
        $open = TillShift::open()->with('warehouse')->get();
        if ($id = $r->integer('shift')) {
            $r->session()->put(self::KEY, $id);
        }

        return $open->firstWhere('id', $r->session()->get(self::KEY)) ?? (Warehouse::choices()->isEmpty() ? $open->first() : null);
    }

    public static function use(Request $r, TillShift $s): void
    {
        $r->session()->put(self::KEY, $s->id);
    }

    /** Tunai di Malaysia dibundarkan kepada 5 sen terdekat, sebab syiling 1 sen tak lagi digunakan. */
    public static function cash(int $sen): int
    {
        return (int) round($sen / 5) * 5;
    }

    public static function open(int $warehouse, int $opening, User $by): TillShift
    {
        return DB::transaction(function () use ($warehouse, $opening, $by) {
            Team::lockForUpdate()->findOrFail($by->team_id);
            $w = Warehouse::open()->findOrFail($warehouse);
            TillShift::open()->where('warehouse_id', $w->id)->exists() && self::no('warehouse', __('The counter at :w is already open.', ['w' => $w->name]));

            return TillShift::create(['warehouse_id' => $w->id, 'user_id' => $by->id, 'opening' => $opening]);
        }, 3);
    }

    /** Syif yang dah dikunci dan masih terbuka. Panggil dalam transaksi sahaja. */
    public static function lock(TillShift $s): TillShift
    {
        $s = TillShift::lockForUpdate()->findOrFail($s->id);
        $s->live || self::no('shift', __('This shift is already closed. Open a new one first.'));

        return $s;
    }

    /** Tunai masuk atau keluar laci, contohnya duit kecil atau bayar penghantar. */
    public static function move(TillShift $s, string $kind, int $sen, string $note, ?string $token, User $by): void
    {
        DB::transaction(function () use ($s, $kind, $sen, $note, $token, $by) {
            $s = self::lock($s);
            if ($token && $s->moves()->where('token', $token)->exists()) {
                return;
            }
            $kind === 'out' && self::enough($s, $sen, 'amount');
            TillMove::create(['till_shift_id' => $s->id, 'user_id' => $by->id, 'kind' => $kind, 'amount' => $sen, 'note' => $note, 'token' => $token]);
        }, 3);
    }

    /** Pulangan duit yang diambil dari laci. Syif mesti dah dikunci. */
    public static function refund(TillShift $s, OrderReturn $r, int $sen, User $by): void
    {
        $sen = self::cash($sen);
        self::enough($s, $sen, 'refund');
        TillMove::create(['till_shift_id' => $s->id, 'user_id' => $by->id, 'order_return_id' => $r->id, 'kind' => 'refund', 'amount' => $sen]);
    }

    public static function close(TillShift $s, int $counted, ?string $note, User $by): TillShift
    {
        return DB::transaction(function () use ($s, $counted, $note, $by) {
            $s = self::lock($s);
            $s->update(['live' => null, 'closer_id' => $by->id, 'closed_at' => now(), 'counted' => $counted, 'expected' => self::sums($s)->expected, 'note' => $note]);

            return $s;
        }, 3);
    }

    /**
     * Angka satu syif. Jualan yang kemudian dipulangkan masih dikira, sebab duitnya memang masuk; yang keluar dikira sebagai pulangan.
     *
     * @return object{n:int,rm:int,pay:Collection,in:int,out:int,refund:int,cash:int,expected:int}
     */
    public static function sums(TillShift $s): object
    {
        $got = $s->orders()->reorder()->toBase()->selectRaw('pay_by, count(*) as n, sum(total + rounding) as rm')->groupBy('pay_by')->get()->keyBy('pay_by');
        $pay = collect(self::payNames())->map(fn ($n, $k) => (object) ['name' => $n, 'n' => (int) ($got[$k]->n ?? 0), 'rm' => (int) ($got[$k]->rm ?? 0)]);
        $mv = $s->moves()->reorder()->toBase()->selectRaw('kind, sum(amount) as rm')->groupBy('kind')->pluck('rm', 'kind');
        [$in, $out, $back] = array_map(fn ($k) => (int) ($mv[$k] ?? 0), ['in', 'out', 'refund']);
        $cash = $pay['cash']->rm;

        return (object) ['n' => $pay->sum('n'), 'rm' => $pay->sum('rm'), 'pay' => $pay, 'in' => $in, 'out' => $out, 'refund' => $back, 'cash' => $cash, 'expected' => $s->opening + $cash + $in - $out - $back];
    }

    /** Produk untuk skrin jualan. Yang paling laku sebulan ini di atas. */
    public static function products(): Collection
    {
        $hot = DB::table('order_items as i')->join('orders as o', 'o.id', '=', 'i.order_id')->where('o.team_id', app(Tenant::class)->id)->where('o.created_at', '>=', now()->subDays(30))
            ->whereNotNull('i.product_id')->groupBy('i.product_id')->selectRaw('i.product_id, sum(i.qty) as n')->pluck('n', 'product_id');

        return Product::where('active', true)->with(['stocks', 'parts.stocks'])->orderBy('name')->orderBy('variant')->limit(1000)->get()->sortByDesc(fn ($p) => (int) ($hot[$p->id] ?? 0))->values();
    }

    /** Resit dalam WhatsApp, ditulis dalam bahasa mesej kedai. */
    public static function text(Order $o, Team $t): string
    {
        $l = BuyerDesk::prefs($t)['lang'];

        return implode("\n", [__('Receipt #:n from :shop', ['n' => $o->number, 'shop' => $t->name], $l), '', ...$o->items->map(fn ($i) => "$i->qty x ".trim("$i->name $i->variant").', '.rm($i->qty * $i->price)),
            ...($o->discount ? [__('Discount', [], $l).': '.rm(-$o->discount)] : []), __('Total', [], $l).': '.rm($o->due()), '', __('Thank you for shopping with us!', [], $l)]);
    }

    private static function enough(TillShift $s, int $sen, string $key): void
    {
        $ada = self::sums($s)->expected;
        $sen > $ada && self::no($key, __('The till only has :rm.', ['rm' => rm(max(0, $ada))]));
    }

    private static function no(string $key, string $why): never
    {
        throw ValidationException::withMessages([$key => $why]);
    }
}
