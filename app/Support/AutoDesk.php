<?php

namespace App\Support;

use App\Models\CourierRule;
use App\Models\Order;
use App\Models\Product;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Kerja yang Orderia buat sendiri: pilih courier, gerakkan order yang dah sedia, dan batalkan yang tak dibayar.
 * Semuanya bermula dalam keadaan tutup.
 *
 * Tiada satu pun belanja duit. Tempahan courier masih perlu ditekan orang.
 */
class AutoDesk
{
    /** @return array{process:array{on:bool,skip:list<string>,pays:list<string>,max:?int},cancel:array{on:bool,days:int},courier:?string} */
    public static function prefs(Team $t): array
    {
        $a = $t->settings['auto'] ?? [];

        return ['process' => ($a['process'] ?? []) + ['on' => false, 'skip' => [], 'pays' => Order::PAY, 'max' => null], 'cancel' => ($a['cancel'] ?? []) + ['on' => false, 'days' => 3], 'courier' => $a['courier'] ?? null];
    }

    public static function save(Team $t, string $k, mixed $v): void
    {
        $t->update(['settings' => ['auto' => [$k => $v] + ($t->settings['auto'] ?? [])] + ($t->settings ?? [])]);
    }

    // ---------- courier ----------

    /** Peraturan yang boleh dipakai sekarang. Courier yang kedai dah berhenti guna dilangkau. */
    public static function rules(Team $t): Collection
    {
        return CourierRule::where('active', true)->orderBy('rank')->orderBy('id')->get()->filter(fn ($r) => isset($t->couriers()[$r->courier]))->values();
    }

    /** Courier untuk order yang tak kena mana-mana peraturan. */
    public static function usual(Team $t): string
    {
        $k = self::prefs($t)['courier'];
        $all = $t->couriers();

        return isset($all[$k]) ? $k : array_key_first($all);
    }

    /**
     * 'send' bermaksud parcel mesti dihantar, jadi ambil sendiri tak dikira.
     *
     * @param  array{state:?string,pay:string,channel:string,grams:int,total:int,send?:bool}  $x
     * @param  Collection<int,CourierRule>|null  $rules  dibaca sekali sahaja bila banyak order disemak
     * @return array{courier:string,fee:int,why:string}
     */
    public static function courier(Team $t, array $x, ?Collection $rules = null): array
    {
        $no = empty($x['send']) ? null : 'self';
        $r = ($rules ?? self::rules($t))->first(fn ($r) => $r->courier !== $no && $r->fits($x));
        $k = $r?->courier ?? self::usual($t);
        $k = $k === $no ? array_key_first(array_diff_key($t->couriers(), [$no => 1])) ?? $k : $k;

        return ['courier' => $k, 'fee' => $t->couriers()[$k]['fee'], 'why' => self::note(fn () => $r ? $r->text() : __('No rule matched'))];
    }

    /** Berat dan harga barang. @param array<int,int> $qty id produk => bilangan */
    public static function goods(Team $t, Collection $products, array $qty, ?array $steps = null): array
    {
        $steps ??= PriceDesk::steps($products);
        $usual = (int) ($t->settings['pickup']['grams'] ?? 300);

        return ['grams' => (int) $products->sum(fn (Product $p) => $p->weight($usual) * $qty[$p->id]), 'total' => (int) $products->sum(fn (Product $p) => PriceDesk::at($steps[$p->id], $qty[$p->id])[1] * $qty[$p->id])];
    }

    /** Alamat dah berubah, jadi pilih semula. */
    public static function again(Order $o, Team $t): array
    {
        $items = $o->items()->with('product')->get()->filter(fn ($i) => $i->product);

        return self::courier($t, ['state' => $o->state, 'pay' => $o->pay, 'channel' => $o->channel, 'total' => $o->subtotal] + self::goods($t, $items->map->product, $items->pluck('qty', 'product_id')->all()));
    }

    // ---------- proses ----------

    /** Order baru yang sedia dan kena dengan tapisan kedai. */
    public static function fit(array $p)
    {
        return Order::where('status', 'new')->whereNull('hold')->where(fn ($q) => $q->whereNull('ext')->orWhereNotIn('ext_status', ['IN_CANCEL', 'ON_HOLD']))
            ->whereNotIn('channel', $p['skip'])->whereIn('pay', $p['pays'])->when($p['max'] !== null, fn ($q) => $q->where('total', '<=', $p['max']));
    }

    /** Dipanggil setiap kali order jadi sedia, dalam transaksi yang sama. */
    public static function ready(Order $o): bool
    {
        $p = self::prefs(Team::findOrFail($o->team_id))['process'];

        return $p['on'] && self::fit($p)->whereKey($o->id)->exists() && OrderDesk::advance([$o->id], 'new', null, self::note(fn () => __('Automation'))) > 0;
    }

    /** Order yang dah menunggu sebelum automasi dibuka. */
    public static function catchUp(Team $t, User $by): int
    {
        return OrderDesk::advance(self::fit(self::prefs($t)['process'])->orderBy('id')->limit(5000)->pluck('id'), 'new', $by);
    }

    // ---------- batal ----------

    /** Order pindahan bank yang duitnya tak disahkan sampai tempohnya. Yang dah ada resit menunggu kedai, bukan pembeli. */
    public static function unpaid(int $days)
    {
        return Order::where('status', 'new')->whereNull('ext')->where('pay', 'bank')->whereNull('paid_at')->whereNull('proof')->where('created_at', '<', now()->subDays($days))
            // Duit online dah masuk tapi jumlahnya lain. Orang yang patut putuskan.
            ->whereDoesntHave('payments', fn ($q) => $q->stuck())
            // Duitnya dah ditahan di Shopify, cuma kedai belum ambil.
            ->whereDoesntHave('store', fn ($q) => $q->where('money', 'AUTHORIZED'));
    }

    public static function expire(Team $t): int
    {
        $c = self::prefs($t)['cancel'];
        $n = 0;
        foreach ($c['on'] ? self::unpaid($c['days'])->with('payments.link')->orderBy('id')->limit(1000)->get() : [] as $o) {
            // Order pindahan bank pun boleh dibayar online melalui pautan.
            if (! PayDesk::silent($o)) {
                continue;
            }
            try {
                $n += (int) OrderDesk::cancel($o, null, trans_choice('Not paid after :n day|Not paid after :n days', $c['days'], ['n' => $c['days']]), true);
            } catch (ValidationException) {
                // Baru sahaja bergerak atau courier dah ditempah.
            }
        }

        return $n;
    }

    /** Catatan disimpan untuk staf, jadi bahasa pembeli atau sistem luar yang mencetuskannya tak dipakai. */
    private static function note(\Closure $text): string
    {
        if (auth()->check()) {
            return $text();
        }
        $was = app()->getLocale();
        try {
            app()->setLocale(config('orderia.locale'));

            return $text();
        } finally {
            app()->setLocale($was);
        }
    }
}
