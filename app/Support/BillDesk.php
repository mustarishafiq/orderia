<?php

namespace App\Support;

use App\Mail\SubMail;
use App\Models\BillingLink;
use App\Models\Plan;
use App\Models\Platform;
use App\Models\SubBill;
use App\Models\Team;
use App\Models\User;
use App\Support\Pay\Ask;
use App\Support\Pay\Fact;
use App\Support\Pay\Gateway;
use App\Support\Pay\GatewayError;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Yuran langganan kedai kepada pemilik sistem. Tiada caj automatik: setiap tempoh dibayar sendiri melalui pautan.
 *
 * Tempoh hanya bertambah bila Billplz atau CHIP sahkan duitnya, atau bila pemilik rekod pindahan bank.
 */
class BillDesk
{
    /** Bil lama tak dipakai semula, sebab ia mungkin dah tamat di sana. */
    private const REUSE_HOURS = 20;

    public const MONTHS = [1, 12];

    /** Akaun yang boleh dipakai sekarang. Akaun ujian hanya untuk pemilik, supaya tiada kedai dapat tempoh percuma. */
    public static function offered(): ?BillingLink
    {
        $l = BillingLink::mine();

        return $l && ! $l->broken_at && (! $l->test || $l->demo || auth()->user()?->operator) ? $l : null;
    }

    // ---------- tempoh ----------

    /**
     * Apa yang berlaku kalau pelan ni dibayar sekarang.
     *
     * Pelan sama atau lebih kecil bermula selepas tempoh yang ada. Pelan lebih besar bermula terus,
     * dan nilai baki pelan lama jadi hari tambahan.
     *
     * @return array{from:Carbon,until:Carbon,extra:int,now:bool,worth:int}
     */
    public static function plot(Team $t, Plan $p, int $months, int $amount): array
    {
        $s = Sub::of($t);
        $last = $s->live->last();
        $add = fn (Carbon $from) => $from->copy()->startOfDay()->addMonthsNoOverflow($months);
        if ($last && ($last->plan_id === $p->id || $p->month <= $last->plan->month)) {
            return ['from' => $last->end()->copy(), 'until' => $add($last->end()), 'extra' => 0, 'now' => false, 'worth' => $amount];
        }
        $from = now();
        // Hari ini dikira penuh.
        $until = $add($from->copy()->addDay());
        $extra = $left = 0;
        if ($last) {
            $left = (int) $s->live->sum(fn ($b) => self::left($b));
            $rate = max(1, $p->price($months) ?: $p->month * $months) / max(1, $from->diffInDays($until));
            $extra = (int) floor($left / $rate);
        } elseif ($s->state === 'trial') {
            $extra = $s->days() - 1;
        }

        return ['from' => $from, 'until' => $until->addDays(max(0, $extra)), 'extra' => max(0, $extra), 'now' => (bool) $last, 'worth' => $amount + $left];
    }

    /** Nilai hari yang belum dipakai dalam satu tempoh. */
    private static function left(SubBill $b): int
    {
        $all = max(1, $b->from_at->diffInMinutes($b->until_at));

        return (int) floor($b->worth * min(1, max(0, now()->max($b->from_at)->diffInMinutes($b->end())) / $all));
    }

    /** Buka tempoh untuk bil yang dah berbayar. Dipanggil dalam transaksi, dengan kedai dah dikunci. */
    private static function open(SubBill $b, Team $t): void
    {
        $x = self::plot($t, $b->plan, $b->months, $b->amount);
        if ($x['now']) {
            foreach (Sub::of($t)->live as $old) {
                // Tempoh yang belum bermula hilang terus, yang sedang berjalan berhenti sekarang.
                $old->update(['ended_at' => $old->from_at->isFuture() ? $old->from_at : now()]);
            }
        }
        $b->fill(['from_at' => $x['from'], 'until_at' => $x['until'], 'extra_days' => $x['extra'], 'worth' => $x['worth']]);
        $t->update(['sub' => 'plan', 'wants_plan_id' => null]);
    }

    private static function number(): int
    {
        $p = Platform::lockForUpdate()->firstOrFail();
        $p->increment('receipts');

        return $p->receipts;
    }

    // ---------- bayar ----------

    /** Buka bil dan pulangkan alamat untuk membayar. */
    public static function start(Team $t, User $u, Plan $p, int $months): string
    {
        $l = self::offered() ?? throw self::sorry();
        $lock = Cache::lock("yuran:$t->id", 60);
        if (! $lock->block(20)) {
            throw self::sorry();
        }
        try {
            $amount = $p->price($months);
            foreach (SubBill::where('status', 'open')->where('how', 'online')->with('link')->get() as $b) {
                self::check($b, 0);
                if ($b->refresh()->status !== 'open') {
                    continue;
                }
                if ($b->url && $b->billing_link_id === $l->id && $b->plan_id === $p->id && $b->months === $months && $b->amount === $amount && $b->created_at->gt(now()->subHours(self::REUSE_HOURS))) {
                    return $l->demo ? route('billing.demo', $b->id) : $b->url;
                }
                self::close($b);
            }
            $b = SubBill::create(['team_id' => $t->id, 'user_id' => $u->id, 'plan_id' => $p->id, 'plan_name' => $p->name, 'months' => $months, 'amount' => $amount, 'billing_link_id' => $l->id, 'test' => $l->test]);
            try {
                $x = Gateway::for($l)->create(new Ask(id: $b->id, amount: $amount, title: config('app.name').' '.$p->name, detail: $b->length().', '.$t->name, code: "SUB-$b->id",
                    name: $u->name, email: $u->email, phone: $t->phone, back: route('billing.back', $b->id), cancel: route('billing'), demo: route('billing.demo', $b->id), hook: Gateway::hook($l)));
            } catch (GatewayError $e) {
                $b->delete();
                self::failed($l, $e);
                throw self::sorry();
            }
            if ($x['test'] && ! $l->test) {
                // Kunci ujian dalam akaun yang ditanda sebenar.
                $l->update(['test' => true]);
                $b->update(['ref' => $x['ref'], 'test' => true]);
                self::close($b->setRelation('link', $l));
                throw self::sorry();
            }
            $b->update($x);

            return $x['url'];
        } finally {
            $lock->release();
        }
    }

    private static function sorry(): ValidationException
    {
        return ValidationException::withMessages(['pay' => __('Online payment is not available right now. Try again in a while.')]);
    }

    private static function failed(BillingLink $l, GatewayError $e): void
    {
        $l->update(['failed' => Str::limit($e->getMessage(), 290), 'failed_at' => now()] + ($e->dead ? ['broken_at' => $l->broken_at ?? now()] : []));
    }

    private static function close(SubBill $b): void
    {
        try {
            $b->ref && $b->link?->secret && Gateway::for($b->link)->close($b->ref);
        } catch (GatewayError) {
            // Kalau dia tetap dibayar, tempohnya ditambah juga.
        }
        SubBill::withoutGlobalScope('team')->whereKey($b->id)->where('status', 'open')->update(['status' => 'closed']);
    }

    /** Tanya penyedia tentang satu bil. */
    public static function check(SubBill $b, int $gap = 8): ?Fact
    {
        if (! $b->ref || ! $b->link?->secret || $b->status !== 'open' || ($gap && $b->checked_at?->gt(now()->subSeconds($gap)))) {
            return null;
        }
        $b->update(['checked_at' => now()]);
        try {
            $f = Gateway::for($b->link)->find($b->ref);
        } catch (GatewayError $e) {
            $e->gone ? $b->update(['status' => 'closed']) : ($e->dead && self::failed($b->link, $e));

            return null;
        }
        if ($f->ref !== $b->ref) {
            return null;
        }
        self::settle($b, $f);

        return $f;
    }

    /** Simpan apa yang penyedia kata. Selamat dipanggil berkali-kali dengan berita yang sama. */
    public static function settle(SubBill $b, Fact $f): void
    {
        if (! $f->paid) {
            $f->shut && SubBill::withoutGlobalScope('team')->whereKey($b->id)->where('status', 'open')->update(['status' => 'closed']);

            return;
        }
        $done = DB::transaction(function () use ($b, $f) {
            $t = Team::lockForUpdate()->findOrFail($b->team_id);
            $b = SubBill::withoutGlobalScope('team')->with('plan')->lockForUpdate()->findOrFail($b->id);
            if ($b->status === 'paid') {
                return null;
            }
            $wrong = ($f->amount !== null && $f->amount !== $b->amount) || ($f->test !== null && $f->test !== $b->test);
            $b->fill(['status' => 'paid', 'paid_at' => $f->at?->isPast() ? $f->at : now(), 'method' => $f->method, 'problem' => $wrong ? 'amount' : null]);
            if (! $wrong) {
                self::open($b, $t);
                $b->number = self::number();
            }
            $b->save();

            return $wrong ? null : $b;
        }, 3);
        $b->refresh();
        $done && self::tell($done->team()->first(), 'paid', $done);
    }

    // ---------- pemilik ----------

    /** Pemilik rekod pindahan bank, atau beri masa percuma. */
    public static function record(Team $t, User $by, Plan $p, int $months, int $amount, string $how, ?string $note): SubBill
    {
        $b = DB::transaction(function () use ($t, $by, $p, $months, $amount, $how, $note) {
            $t = Team::lockForUpdate()->findOrFail($t->id);
            $b = new SubBill(['team_id' => $t->id, 'user_id' => $by->id, 'plan_name' => $p->name, 'months' => $months, 'amount' => $amount, 'how' => $how, 'note' => $note, 'status' => 'paid', 'paid_at' => now()]);
            $b->plan()->associate($p);
            self::open($b, $t);
            // Masa percuma tiada nilai duit, jadi tiada resit.
            $how === 'gift' || $b->number = self::number();
            $b->save();

            return $b;
        }, 3);
        $how === 'gift' || self::tell($t, 'paid', $b);

        return $b;
    }

    /** Bayaran dengan jumlah lain: pemilik terima sahaja tempohnya, atau tanda selesai selepas pulangkan duit. */
    public static function solve(SubBill $b, bool $accept): void
    {
        DB::transaction(function () use ($b, $accept) {
            $t = Team::lockForUpdate()->findOrFail($b->team_id);
            $b = SubBill::withoutGlobalScope('team')->with('plan')->lockForUpdate()->findOrFail($b->id);
            if (! $b->isStuck()) {
                return;
            }
            if ($accept) {
                self::open($b, $t);
                $b->number = self::number();
                $b->problem = null;
            }
            $b->solved_at = now();
            $b->save();
        }, 3);
    }

    public static function end(BillingLink $l): void
    {
        $l->update(['ended_at' => now()]);
    }

    // ---------- berjadual ----------

    /** Bil yang beritanya tak sampai, dan kunci akaun lama yang tak diperlukan lagi. */
    public static function sync(): void
    {
        $all = fn () => SubBill::withoutGlobalScope('team');
        $old = fn (string $since, string $gap) => fn ($q) => $q->where('created_at', '>', now()->sub($since))->where(fn ($w) => $w->whereNull('checked_at')->orWhere('checked_at', '<', now()->sub($gap)));
        foreach ($all()->where('status', 'open')->whereNotNull('ref')->with('link')->where('created_at', '<', now()->subMinutes(3))->where(fn ($q) => $q->where($old('1 hour', '8 minutes'))->orWhere($old('1 day', '55 minutes'))->orWhere($old('30 days', '6 hours')))
            ->orderBy('checked_at')->limit(30)->get() as $b) {
            self::check($b, 0);
        }
        $all()->where('status', 'open')->where(fn ($q) => $q->where('created_at', '<', now()->subDays(30))->orWhere(fn ($w) => $w->whereNull('ref')->where('created_at', '<', now()->subHour())))->update(['status' => 'closed']);
        BillingLink::whereNotNull('ended_at')->whereNotNull('secret')->where('ended_at', '<', now()->subDay())->whereDoesntHave('bills', fn ($q) => $q->withoutGlobalScope('team')->where('status', 'open'))->get()
            ->each->update(['secret' => null, 'sign' => null]);
    }

    /** Peringatan melalui email kepada admin kedai: seminggu sebelum, sehari sebelum, bila tamat, dan bila dikunci. */
    public static function remind(): int
    {
        $n = 0;
        if (! Platform::running()) {
            return 0;
        }
        foreach (Team::where('sub', 'plan')->whereNull('blocked_at')->lazyById(200) as $t) {
            $s = Sub::of($t);
            $kind = match (true) {
                $s->state === 'grace' => 'grace',
                $s->locked() => $s->lock?->gt(now()->subDays(3)) ? 'locked' : null,
                in_array($s->state, ['trial', 'active'], true) => $s->days() <= 1 ? 'soon1' : ($s->days() <= ($s->state === 'trial' ? 3 : 7) ? 'soon7' : null),
                default => null,
            };
            // Tarikh tamat jadi sebahagian tanda, jadi tempoh baru dapat peringatan sendiri.
            $key = "$kind:".$s->end?->format('Y-m-d');
            if ($kind && $t->sub_told !== $key) {
                $t->update(['sub_told' => $key]);
                self::tell($t, $kind);
                $n++;
            }
        }

        return $n;
    }

    public static function tell(Team $t, string $kind, ?SubBill $b = null): void
    {
        $s = Sub::of($t);
        foreach (User::where('team_id', $t->id)->where('role', 'admin')->where('active', true)->whereNotNull('email')->get() as $u) {
            try {
                Mail::to($u->email)->send(new SubMail($t, $u, $kind, $s, $b));
            } catch (\Throwable $e) {
                // Email yang gagal tak patut membatalkan bayaran.
                report($e);
            }
        }
    }
}
