<?php

namespace App\Support;

use App\Models\GatewayLink;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Support\Pay\Ask;
use App\Support\Pay\Fact;
use App\Support\Pay\Gateway;
use App\Support\Pay\GatewayError;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Bayaran online. Order hanya dianggap berbayar bila Billplz atau CHIP sendiri yang kata, melalui berita bertandatangan
 * atau jawapan API. Alamat yang pembeli balik kepadanya tak pernah dipercayai begitu sahaja.
 *
 * Panggilan ke luar tak pernah dibuat dalam transaksi pangkalan data.
 */
class PayDesk
{
    /** Bank tak terima bayaran online bawah RM1. */
    public const LEAST = 100;

    /** Bil lama tak dipakai semula, sebab ia mungkin dah tamat di sana. */
    private const REUSE_HOURS = 20;

    /** Kunci akaun yang dah ditukar disimpan sekejap, untuk bayaran yang sedang berjalan. */
    private const KEEP_HOURS = 24;

    /** Akaun yang boleh menerima bayaran untuk orang yang sedang melihat. Mod ujian hanya untuk staf kedai, sebab duitnya tak wujud. */
    public static function offered(): ?GatewayLink
    {
        $l = GatewayLink::mine();
        $u = auth()->user();
        $staff = $u && $l && $u->team_id === $l->team_id && $u->active && in_array($u->role, User::ROLES, true);

        return $l && ! $l->broken_at && (! $l->test || $l->demo || $staff) ? $l : null;
    }

    /** Order ni masih boleh dibayar online. */
    public static function payable(Order $o): bool
    {
        return in_array($o->pay, Order::OWES, true) && ! $o->paid_at && $o->isOpen() && ! $o->fromMarket() && $o->total >= self::LEAST;
    }

    /** Halaman bayaran untuk pembeli. Tandanya rawak, jadi alamat ni sendiri yang jadi kunci. */
    public static function url(Order $o): string
    {
        $o->pay_key || $o->update(['pay_key' => self::key()]);

        return route('pay.show', $o->pay_key);
    }

    public static function key(): string
    {
        return Str::lower(Str::random(24));
    }

    /** Bila order online ni dibatalkan sendiri kalau tak dibayar. */
    public static function deadline(Order $o, ?GatewayLink $l): ?Carbon
    {
        return $l?->hours && $o->pay === 'online' && $o->status === 'new' && ! $o->paid_at ? $o->created_at->copy()->addHours($l->hours) : null;
    }

    /** Buka bil dan pulangkan alamat untuk pembeli membayar. Bil yang masih elok dipakai semula, supaya pembeli tak terbayar dua kali. */
    public static function start(Order $o, ?string $email = null): string
    {
        $l = self::offered() ?? throw self::sorry();
        $lock = Cache::lock("bayar:$o->id", 60);
        if (! $lock->block(20)) {
            throw self::sorry();
        }
        try {
            $o->refresh();
            $email && ! $o->email && $o->update(['email' => $email]);
            foreach ($o->payments()->whereIn('status', ['open', 'closing'])->with('link')->get() as $p) {
                self::check($p, 0);
            }
            $o->refresh();
            if (! self::payable($o)) {
                throw ValidationException::withMessages(['pay' => $o->total < self::LEAST ? __('Online payment starts from RM1.00. Contact the shop.') : ($o->paid_at ? __('This order is already paid. Thank you.') : __('This order can no longer be paid.'))]);
            }
            $old = $o->payments()->where('status', 'open')->where('gateway_link_id', $l->id)->where('amount', $o->total)->whereNotNull('url')->where('created_at', '>', now()->subHours(self::REUSE_HOURS))->first();
            if ($old) {
                return $l->demo ? route('pay.demo', [$o->pay_key, $old->id]) : $old->url;
            }
            self::shut($o);
            $p = Payment::create(['order_id' => $o->id, 'gateway_link_id' => $l->id, 'amount' => $o->total, 'test' => $l->test]);
            $o->pay_key || $o->update(['pay_key' => self::key()]);
            try {
                $x = Gateway::for($l)->create(new Ask(id: $p->id, amount: $p->amount, title: __('Order #:n', ['n' => $o->number]), detail: $o->load('items')->items->map(fn ($i) => "$i->qty x $i->name")->implode(', '), code: "#$o->number",
                    name: $o->name, email: $o->email, phone: $o->phone, back: route('pay.back', [$o->pay_key, $p->id]), cancel: route('pay.show', $o->pay_key), demo: route('pay.demo', [$o->pay_key, $p->id]), hook: Gateway::hook($l), until: self::deadline($o, $l)));
            } catch (GatewayError $e) {
                $p->delete();
                self::failed($l, $e);
                throw self::sorry();
            }
            // Kunci ujian dalam akaun yang ditanda sebenar: hentikan sebelum orang "membayar" tanpa duit.
            if ($x['test'] && ! $l->test) {
                $l->update(['test' => true]);
                $p->update(['ref' => $x['ref'], 'test' => true, 'status' => 'closing']);
                self::sweep($o->id);
                throw self::sorry();
            }
            $p->update($x);

            return $x['url'];
        } finally {
            $lock->release();
        }
    }

    private static function sorry(): ValidationException
    {
        return ValidationException::withMessages(['pay' => __('Online payment is not available right now. Try again in a while, or contact the shop.')]);
    }

    private static function failed(GatewayLink $l, GatewayError $e): void
    {
        $l->update(['failed' => Str::limit($e->getMessage(), 290), 'failed_at' => now()] + ($e->dead ? ['broken_at' => $l->broken_at ?? now()] : []));
    }

    /** Tanya penyedia tentang satu bil. $gap: jangan tanya lagi dalam tempoh ni (saat). @return ?Fact kosong kalau tak dapat jawapan */
    public static function check(Payment $p, int $gap = 8): ?Fact
    {
        if (! $p->ref || ! $p->link?->secret || in_array($p->status, ['paid', 'closed'], true) || ($gap && $p->checked_at?->gt(now()->subSeconds($gap)))) {
            return null;
        }
        $p->update(['checked_at' => now()]);
        try {
            $f = Gateway::for($p->link)->find($p->ref);
        } catch (GatewayError $e) {
            $e->gone ? $p->update(['status' => 'closed']) : ($e->dead && self::failed($p->link, $e));

            return null;
        }
        if ($f->ref !== $p->ref) {
            return null;
        }
        self::settle($p, $f);

        return $f;
    }

    /** Simpan apa yang penyedia kata. Selamat dipanggil berkali-kali dengan berita yang sama. */
    public static function settle(Payment $p, Fact $f): void
    {
        if (! $f->paid) {
            $f->shut && Payment::whereKey($p->id)->whereIn('status', ['open', 'closing'])->update(['status' => 'closed']);

            return;
        }
        $paid = DB::transaction(function () use ($p, $f) {
            // Susunan kunci sama di semua tempat: order dulu, kemudian bayaran.
            $o = Order::lockForUpdate()->findOrFail($p->order_id);
            $p = Payment::lockForUpdate()->findOrFail($p->id);
            if ($p->status === 'paid') {
                return false;
            }
            $wrong = ($f->amount !== null && $f->amount !== $p->amount) || $p->amount !== $o->total || ($f->test !== null && $f->test !== $p->test);
            $p->fill(['status' => 'paid', 'paid_at' => $f->at?->isPast() ? $f->at : now(), 'method' => $f->method, 'problem' => match (true) {
                in_array($o->status, Order::VOID, true) => 'late',
                $o->paid_at !== null => 'twice',
                $wrong => 'amount',
                default => null,
            }])->save();
            $note = implode(', ', array_filter([$p->methodName(), $p->link->name(), rm($f->amount ?? $p->amount), $p->test ? __('test payment') : null]));
            $p->problem ? OrderDesk::log($o->id, null, 'payodd', $p->trouble()[0].'. '.$note) : OrderDesk::settled($o, $note);

            return true;
        }, 3);
        $p->refresh();
        $paid && self::shut($p->order()->first());
    }

    // ---------- tutup ----------

    /** Order dah dibayar atau dibatalkan, jadi bil yang lain tak patut boleh dibayar lagi. */
    public static function shut(Order $o): void
    {
        if (Payment::where('order_id', $o->id)->where('status', 'open')->update(['status' => 'closing', 'checked_at' => null])) {
            app()->runningInConsole() && ! app()->runningUnitTests() ? self::sweep($o->id) : defer(fn () => self::sweep($o->id, $o->team_id));
        }
    }

    /** Tutup bil di sebelah penyedia. Yang gagal dicuba lagi oleh payments:sync. */
    public static function sweep(?int $order = null, ?int $team = null): void
    {
        $tenant = app(Tenant::class);
        $was = $tenant->id;
        $team && $tenant->id = $team;
        try {
            $q = Payment::where('status', 'closing')->with('link')->when($order, fn ($q) => $q->where('order_id', $order), fn ($q) => $q->where(fn ($w) => $w->whereNull('checked_at')->orWhere('checked_at', '<', now()->subMinutes(10))));
            foreach ($q->orderBy('id')->limit(20)->get() as $p) {
                self::close($p);
            }
        } finally {
            $tenant->id = $was;
        }
    }

    private static function close(Payment $p): void
    {
        if (! $p->ref || ! $p->link->secret) {
            $p->update(['status' => 'closed']);

            return;
        }
        // Mungkin dibayar sekejap tadi, jadi tanya dulu.
        $f = self::check($p, 0);
        if (! $f || $f->paid || $f->busy || $p->refresh()->status !== 'closing') {
            return;
        }
        try {
            Gateway::for($p->link)->close($p->ref);
            $p->update(['status' => 'closed']);
        } catch (GatewayError $e) {
            $e->gone && $p->update(['status' => 'closed']);
        }
    }

    /** Berhenti guna akaun ni. Kuncinya dibuang bila bayaran terakhir selesai. */
    public static function end(GatewayLink $l): void
    {
        $l->update(['ended_at' => now()]);
        $l->payments()->where('status', 'open')->update(['status' => 'closing', 'checked_at' => null]);
    }

    // ---------- berjadual ----------

    /** Untuk satu kedai: tanya tentang bil yang beritanya tak sampai, tutup yang patut ditutup, dan batalkan order yang tamat tempoh. */
    public static function sync(): void
    {
        self::sweep();
        $old = fn (string $since, string $gap) => fn ($q) => $q->where('created_at', '>', now()->sub($since))->where(fn ($w) => $w->whereNull('checked_at')->orWhere('checked_at', '<', now()->sub($gap)));
        // Bil baru ditanya lebih kerap. Billplz menghadkan soalan, jadi tak semua ditanya setiap kali.
        $wait = Payment::where('status', 'open')->whereNotNull('ref')->with('link')->where('created_at', '<', now()->subMinutes(3))
            ->where(fn ($q) => $q->where($old('1 hour', '8 minutes'))->orWhere($old('1 day', '55 minutes'))->orWhere($old('40 days', '6 hours')));
        foreach ($wait->orderBy('checked_at')->limit(30)->get() as $p) {
            self::check($p, 0);
        }
        // Bil yang tak sempat dibuka, atau yang dah terlalu lama.
        Payment::where('status', 'open')->where(fn ($q) => $q->where('created_at', '<', now()->subDays(40))->orWhere(fn ($w) => $w->whereNull('ref')->where('created_at', '<', now()->subHour())))->update(['status' => 'closed']);
        self::methods();
        self::expire();
        self::sweep();
        foreach (GatewayLink::whereNotNull('ended_at')->whereNotNull('secret')->where('ended_at', '<', now()->subHours(self::KEEP_HOURS))->whereDoesntHave('payments', fn ($q) => $q->whereIn('status', ['open', 'closing']))->get() as $l) {
            $l->update(['secret' => null, 'sign' => null]);
        }
    }

    /** Berita Billplz tak menyebut cara bayar, jadi ditanya kemudian. */
    private static function methods(): void
    {
        foreach (Payment::where('status', 'paid')->whereNull('method')->where('paid_at', '>', now()->subDay())->whereHas('link', fn ($q) => $q->where('kind', 'billplz')->where('demo', false)->whereNotNull('secret'))->with('link')->orderByDesc('id')->limit(15)->get() as $p) {
            try {
                $p->update(['method' => Gateway::for($p->link)->method($p->ref) ?? 'other']);
            } catch (GatewayError) {
                return;
            }
        }
    }

    private static function expire(): void
    {
        $l = GatewayLink::mine();
        if (! $l?->hours) {
            return;
        }
        foreach (Order::where('status', 'new')->where('pay', 'online')->whereNull('paid_at')->where('created_at', '<', now()->subHours($l->hours))
            // Duitnya dah masuk tapi jumlahnya lain. Orang yang patut putuskan.
            ->whereDoesntHave('payments', fn ($q) => $q->stuck())->with('payments.link')->orderBy('id')->limit(300)->get() as $o) {
            if (! self::silent($o)) {
                continue;
            }
            try {
                OrderDesk::cancel($o, null, trans_choice('Not paid after :n hour|Not paid after :n hours', $l->hours, ['n' => $l->hours]), true);
            } catch (ValidationException) {
                // Baru sahaja bergerak.
            }
        }
    }

    /** Tiada duit yang sedang masuk untuk order ni. Kalau tak dapat jawapan, tunggu: lebih baik lambat batal daripada batalkan order yang dah dibayar. */
    public static function silent(Order $o): bool
    {
        foreach ($o->loadMissing('payments.link')->payments->whereIn('status', ['open', 'closing'])->filter(fn ($p) => $p->ref && $p->link->secret) as $p) {
            $f = self::check($p, 0);
            if ((! $f && $p->refresh()->status !== 'closed') || $f?->paid || $f?->busy) {
                return false;
            }
        }

        return true;
    }

    // ---------- staf ----------

    /** Kedai dah pulangkan duit di Billplz atau CHIP, atau dah selesaikan dengan pembeli. */
    public static function solve(Payment $p, User $by): void
    {
        DB::transaction(function () use ($p, $by) {
            $p = Payment::lockForUpdate()->findOrFail($p->id);
            if ($p->isStuck()) {
                $p->update(['solved_at' => now(), 'solved_by' => $by->id]);
                OrderDesk::log($p->order_id, $by, 'payback', $p->link->name().', '.rm($p->amount));
            }
        }, 3);
    }
}
