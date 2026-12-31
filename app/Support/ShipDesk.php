<?php

namespace App\Support;

use App\Models\CourierBatch;
use App\Models\CourierLink;
use App\Models\Order;
use App\Models\OrderReturn;
use App\Models\Shipment;
use App\Models\Team;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\Courier\CourierError;
use App\Support\Courier\EasyParcel;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Tempahan courier.
 *
 * Tempahan guna duit, jadi rekod disimpan dulu sebelum permintaan dihantar. Kalau jawapan tak sampai, permintaan
 * yang sama dihantar semula dengan kunci yang sama, dan EasyParcel tak akan buat tempahan kedua.
 */
class ShipDesk
{
    /** Had satu tempahan. EasyParcel hadkan 120 harga seminit. */
    public const MAX = 100;

    /** Order yang boleh ditempah sekarang. */
    public static function ready(Collection|array $ids)
    {
        return Order::whereIn('id', $ids)->whereIn('status', ['new', 'processing', 'ready'])->whereNull('hold')->whereNull('ext')->where('courier', '!=', 'self')->whereDoesntHave('shipment');
    }

    /** Nombor yang courier di Malaysia boleh hubungi. */
    private static function local(string $phone): bool
    {
        return (bool) preg_match('/^60\d{8,10}$/', $phone);
    }

    public static function grams(Order $o, array $pickup): int
    {
        return max(100, (int) $o->items->sum(fn ($i) => $i->qty * $i->product->weight($pickup['grams'])));
    }

    /**
     * Servis yang boleh ambil setiap order, paling murah dulu. Alamat dan berat yang sama hanya ditanya sekali.
     *
     * @return array<int,array<int,array{id:string,name:string,courier:string,price:int,fee:int}>> id order => servis
     */
    public static function quotes(Collection $orders, Team $team): array
    {
        $places = self::places($orders, $team);
        $api = EasyParcel::mine();
        $ask = $of = [];
        foreach ($orders as $o) {
            $from = $places[$o->warehouse_id];
            if (! self::local($o->phone)) {
                continue;
            }
            $to = array_filter(['postcode' => $o->postcode, 'subdivision_code' => config("orderia.state_codes.$o->state"), 'country' => 'MY']);
            $kg = self::kg(self::grams($o, $from));
            $k = "harga-$team->id-".md5(json_encode([$to, $kg, $from]));
            $of[$o->id] = $k;
            Cache::has($k) || $ask[$k] = ['sender' => array_filter(['postcode' => $from['postcode'], 'subdivision_code' => config("orderia.state_codes.{$from['state']}"), 'country' => 'MY']), 'receiver' => $to, 'weight' => $kg] + self::box($from);
        }
        foreach (array_chunk($ask, 50, true) as $part) {
            $got = $api->quotes(array_values($part));
            foreach (array_keys($part) as $i => $k) {
                if (($got[$i]['input']['receiver']['postcode'] ?? null) !== $part[$k]['receiver']['postcode']) {
                    throw new CourierError(__('EasyParcel gave an answer Orderia could not read. Try again.'));
                }
                Cache::put($k, self::services($got[$i]['quotations'] ?? []), 600);
            }
        }

        return $orders->mapWithKeys(fn ($o) => [$o->id => isset($of[$o->id]) ? self::fits(Cache::get($of[$o->id], []), self::cod($o)) : []])->all();
    }

    /** Tempat ambil bagi setiap gudang yang terlibat. @return array<int|string,array> id gudang => alamat dan saiz parcel */
    public static function places(Collection $orders, Team $team): array
    {
        $all = Warehouse::whereIn('id', $orders->pluck('warehouse_id')->filter())->get()->keyBy('id');

        return $orders->pluck('warehouse_id')->unique()->mapWithKeys(fn ($id) => [$id => $team->pickup($all[$id] ?? null)
            ?? throw new CourierError(empty($team->settings['pickup']) || Warehouse::count() < 2 ? __('Fill in the pickup address in Settings first.') : __('Fill in the pickup address of :w first.', ['w' => ($all[$id] ?? Warehouse::main())->name]))])->all();
    }

    /** Hanya courier yang Orderia kenal, yang datang ambil dan hantar sampai pintu. */
    private static function services(array $quotes): array
    {
        $out = [];
        foreach ($quotes as $q) {
            $c = $q['courier'] ?? [];
            $name = preg_replace('/[^a-z]/', '', Str::lower($c['courier_name'] ?? ''));
            $key = array_find_key(config('orderia.courier_words'), fn ($words) => Str::contains($name, $words));
            if (! $key || ! ($c['is_pickup'] ?? false) || ($c['is_deliver_to_point'] ?? false) || ($q['pricing']['currency'] ?? '') !== 'MYR') {
                continue;
            }
            $cod = collect($q['features'] ?? [])->pluck('cod')->filter()->first();
            $rm = fn ($k) => sen(str_replace('MYR', '', (string) ($cod[$k] ?? 0)));
            $out[] = ['id' => (string) $c['service_id'], 'name' => trim(preg_replace('/\s*\(\s*pick[ -]?up\s*\)/i', '', (string) $c['service_name'])), 'courier' => $key, 'price' => sen($q['pricing']['total_amount'] ?? 0),
                'cod' => ($cod['available'] ?? false) ? ['min' => $rm('min_cod_amount'), 'max' => $rm('max_cod_amount'), 'least' => $rm('min_cod_charges'), 'rate' => (float) ($cod['cod_charging_rate'] ?? 0)] : null];
        }

        return $out;
    }

    /** Buang servis yang tak boleh kutip COD sebanyak ini, dan kira caj COD. */
    private static function fits(array $services, int $cod): array
    {
        return collect($services)->filter(fn ($s) => ! $cod || ($s['cod'] && $cod >= $s['cod']['min'] && (! $s['cod']['max'] || $cod <= $s['cod']['max'])))
            ->map(fn ($s) => ['fee' => $cod ? max($s['cod']['least'], (int) round($cod * $s['cod']['rate'] / 100)) : 0] + Arr::except($s, 'cod'))
            ->sortBy(fn ($s) => $s['price'] + $s['fee'])->values()->all();
    }

    /** Duit yang courier perlu kutip. */
    public static function cod(Order $o): int
    {
        return $o->pay === 'cod' && ! $o->paid_at ? $o->total : 0;
    }

    /**
     * @param  array<int,string>  $pick  id order => id servis
     * @param  int  $seen  jumlah harga yang staf nampak masa tekan butang
     */
    public static function book(array $pick, Carbon $on, int $seen, string $token, User $by): CourierBatch
    {
        if ($old = CourierBatch::where('token', $token)->first()) {
            return $old;
        }
        $team = $by->team;
        $orders = self::ready(array_keys($pick))->with('items.product')->orderBy('id')->limit(self::MAX)->get();
        if ($orders->count() !== count($pick)) {
            self::no(__('Some of these orders have changed since you opened this page. Check them again.'));
        }
        $quotes = self::quotes($orders, $team);
        $use = [];
        foreach ($orders as $o) {
            $use[$o->id] = collect($quotes[$o->id])->firstWhere('id', $pick[$o->id]) ?? self::no(__('Order #:n can no longer use that courier. Choose again.', ['n' => $o->number]));
        }
        if (collect($use)->sum(fn ($s) => $s['price'] + $s['fee']) > $seen) {
            self::no(__('Prices went up since you opened this page. Check the new total.'));
        }
        $places = self::places($orders, $team);
        $batch = DB::transaction(function () use ($orders, $use, $places, $on, $token, $by) {
            // Kunci semula: orang lain mungkin tempah atau ubah order yang sama tadi.
            $now = self::ready($orders->pluck('id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            foreach ($orders as $o) {
                if (! isset($now[$o->id]) || $now[$o->id]->updated_at->ne($o->updated_at)) {
                    self::no(__('Some of these orders have changed since you opened this page. Check them again.'));
                }
            }
            $b = CourierBatch::create(['user_id' => $by->id, 'token' => $token, 'key' => (string) Str::uuid(), 'pickup_on' => $on, 'body' => ['auto_apply_coupon' => true, 'shipment' => $orders->map(fn ($o) => self::parcel($o, $use[$o->id]['id'], $places[$o->warehouse_id], $on))->all()]]);
            foreach ($orders as $o) {
                $s = $use[$o->id];
                Shipment::create(['order_id' => $o->id, 'courier_batch_id' => $b->id, 'courier' => $s['courier'], 'service_id' => $s['id'], 'service' => Str::limit($s['name'], 117), 'grams' => self::grams($o, $places[$o->warehouse_id]), 'price' => $s['price'] + $s['fee'], 'cod' => self::cod($o)]);
            }

            return $b;
        }, 3);
        self::send($batch);

        return $batch->refresh();
    }

    /** Hantar kali pertama, atau hantar semula permintaan yang sama selepas jawapan tak sampai. */
    public static function send(CourierBatch $b): void
    {
        $again = $b->sent_at !== null;
        $b->update(['status' => 'sending', 'sent_at' => now()]);
        try {
            $got = EasyParcel::mine()->submit($b->body, $b->key);
        } catch (CourierError $e) {
            // Hantaran pertama mungkin dah ditempah dan dibayar. Ia hanya gagal kalau EasyParcel sendiri menolaknya.
            $e->unsure || ($again && $e->blocked) ? $b->update(['status' => 'unsure']) : self::settle($b, [], $e->getMessage());

            return;
        }
        self::settle($b, collect($got)->flatMap(fn ($x) => isset($x['shipments']) ? $x['shipments'] : [$x])->all());
    }

    /** Cocokkan jawapan dengan rekod. $why diisi bila semua ditolak. */
    private static function settle(CourierBatch $b, array $rows, ?string $why = null): void
    {
        DB::transaction(function () use ($b, $rows, $why) {
            $wait = $b->shipments()->where('status', 'pending')->with('order')->lockForUpdate()->get()->keyBy(fn ($s) => (string) $s->order->number);
            $lost = [];
            foreach ($rows as $r) {
                $n = Str::after((string) ($r['reference'] ?? ''), '#');
                $s = $wait->pull($n);
                if (! $s) {
                    $lost[] = $r;
                } elseif (($r['status'] ?? '') === 'success' && ! empty($r['shipment_number'])) {
                    self::booked($s, $r, $b->user);
                } else {
                    self::failed($s, self::reason($r));
                }
            }
            // Jawapan ralat kadang-kadang tiada rujukan. Yang selebihnya hanya dianggap gagal kalau tiada kejayaan yang tak bertuan.
            $sure = $why || ($lost && ! collect($lost)->contains(fn ($r) => ($r['status'] ?? '') === 'success'));
            if ($sure) {
                $wait->each(fn ($s) => self::failed($s, $why ?? self::reason($lost[0])));
                $wait = collect();
            }
            $b->update($wait->isEmpty() ? ['status' => 'done', 'body' => null] : ['status' => 'unsure']);
        }, 3);
    }

    private static function reason(array $r): string
    {
        return Str::limit(collect($r['errors'] ?? [])->flatten()->filter(fn ($x) => is_string($x))->implode(' ') ?: (string) ($r['message'] ?? __('EasyParcel gave no reason.')), 290);
    }

    private static function booked(Shipment $s, array $r, ?User $by): void
    {
        $price = isset($r['pricing_breakdown']['total_paid_amount']) ? sen($r['pricing_breakdown']['total_paid_amount']) : $s->price;
        $s->update(['status' => 'booked', 'number' => $r['shipment_number'], 'price' => $price]);
        $s->order->update(['courier' => $s->courier, 'courier_cost' => $price]);
        OrderDesk::log($s->order_id, $by, 'booked', $s->courierInfo()['name'].', '.rm($price));
        self::awb($s, $r['awb_number'] ?? null, ($r['awb_urls_by_format']['A6'] ?? null) ?: ($r['awb_url'] ?? null), $r['tracking_url'] ?? null);
    }

    private static function failed(Shipment $s, string $why): void
    {
        $s->update(['status' => 'failed', 'live' => null, 'error' => $why]);
    }

    public static function awb(Shipment $s, ?string $awb, ?string $label, ?string $track): void
    {
        $web = fn ($u) => is_string($u) && (str_starts_with($u, 'https://') || $u === 'demo') && strlen($u) <= 500 ? $u : null;
        $s->update(array_filter(['awb' => $awb, 'label_url' => $web($label), 'track_url' => $web($track)]));
        if ($awb && $s->order->tracking !== $awb) {
            $s->order->update(['tracking' => $awb]);
            BuyerDesk::tell([$s->order_id], 'shipped');
            StoreDesk::mark([$s->order_id], 'tracking');
        }
    }

    /** Kemas kini daripada courier. Order bergerak sendiri bila parcel diambil atau sampai. */
    public static function moved(Shipment $s, int $code, ?string $text, ?Carbon $at): void
    {
        DB::transaction(function () use ($s, $code, $text, $at) {
            $o = Order::lockForUpdate()->find($s->order_id);
            $s = Shipment::lockForUpdate()->find($s->id);
            // Berita lama boleh sampai lewat, dan berita yang sama boleh sampai dua kali.
            if (! $o || $s->status !== 'booked' || ($at && $s->track_at?->gt($at))) {
                return;
            }
            if ($code === Shipment::CANCELLED) {
                self::drop($s, $o, null);

                return;
            }
            $s->update(['track_code' => $code, 'track_text' => $text ? Str::limit($text, 190) : $s->track_text, 'track_at' => $at ?? now()]);
            if (! in_array($code, [Shipment::COLLECTED, Shipment::MOVING, Shipment::DELIVERED, Shipment::RETURNED], true)) {
                return;
            }
            foreach (['new', 'processing', 'ready'] as $from) {
                OrderDesk::advance([$o->id], $from, null);
            }
            $code === Shipment::DELIVERED && OrderDesk::advance([$o->id], 'shipped', null);
            $o->refresh();
            $by = $s->batch->user;
            if ($code === Shipment::RETURNED && $by && $o->status === 'shipped' && ! OrderReturn::where('order_id', $o->id)->where('status', '!=', 'cancelled')->exists()) {
                ReturnDesk::open($o->load('items'), ['token' => null, 'reason' => 'undelivered', 'parcel' => true, 'tracking' => $s->awb, 'note' => $text ? Str::limit($text, 190) : null], array_filter(ReturnDesk::left($o)), $by);
            }
        }, 3);
    }

    public static function cancel(Shipment $s, User $by): void
    {
        if ($s->status !== 'booked') {
            self::no(__('This booking can no longer be cancelled.'));
        }
        $r = EasyParcel::mine()->cancel($s->number, 'Cancelled by seller');
        if (($r['status'] ?? '') !== 'success' && ! str_contains(Str::lower($r['message'] ?? ''), 'already cancelled')) {
            throw new CourierError(__('EasyParcel: :why', ['why' => Str::limit((string) ($r['message'] ?? __('EasyParcel gave no reason.')), 250)]));
        }
        DB::transaction(function () use ($s, $by) {
            $o = Order::lockForUpdate()->find($s->order_id);
            $s = Shipment::lockForUpdate()->find($s->id);
            $s->live && self::drop($s, $o, $by);
        }, 3);
    }

    private static function drop(Shipment $s, Order $o, ?User $by): void
    {
        $s->update(['status' => 'cancelled', 'live' => null]);
        $o->update(['courier_cost' => null] + ($o->tracking === $s->awb ? ['tracking' => null] : []));
        OrderDesk::log($o->id, $by, 'unbooked', $s->courierInfo()['name']);
    }

    /** Kunci EasyParcel dah luput dan staf dah semak sendiri: tempahan ni memang tiada di sana. */
    public static function giveUp(CourierBatch $b): void
    {
        if (! $b->unsure() || $b->canResend()) {
            self::no(__('Check with EasyParcel first.'));
        }
        self::settle($b, [], __('Marked as not booked after checking EasyParcel.'));
    }

    /** Tanya nombor tracking dan perkembangan parcel. Untuk kedai yang sedang dilayan sahaja. */
    public static function sync(?array $only = null, int $max = 300): int
    {
        if (! CourierLink::works()) {
            return 0;
        }
        $api = EasyParcel::mine();
        $n = 0;
        $bad = null;
        $q = fn () => Shipment::with('order')->where('status', 'booked')->when($only, fn ($q) => $q->whereIn('id', $only))->orderBy('checked_at')->orderBy('id');
        foreach ($q()->whereNull('awb')->limit(min(60, $max))->get() as $s) {
            // Dicatat dulu, supaya tempahan yang bermasalah pergi ke belakang barisan dan tak menghalang yang lain.
            $s->update(['checked_at' => now()]);
            try {
                $d = $api->details($s->number)['shipment_details'] ?? [];
            } catch (CourierError $e) {
                $bad = $e;
                if ($e->blocked) {
                    throw $e;
                } elseif ($e->unsure) {
                    break;
                }

                continue;
            }
            if (! empty($d['awb_number'])) {
                self::awb($s, $d['awb_number'], $d['awb_url'] ?? null, $d['tracking_url'] ?? null);
                $n++;
            } elseif (($d['shipment_status_code'] ?? null) === Shipment::CANCELLED) {
                self::moved($s, Shipment::CANCELLED, null, null);
            }
        }
        foreach ($q()->whereNotNull('awb')->where(fn ($w) => $w->whereNull('track_code')->orWhereNotIn('track_code', [Shipment::DELIVERED, Shipment::RETURNED]))->limit($max)->get()->chunk(50) as $part) {
            $by = $part->keyBy('awb');
            Shipment::whereIn('id', $part->pluck('id'))->update(['checked_at' => now()]);
            try {
                $got = $api->track($part->pluck('awb')->values()->all());
            } catch (CourierError $e) {
                $bad = $e;
                if ($e->blocked || $e->unsure) {
                    break;
                }

                continue;
            }
            foreach ($got as $r) {
                if (($s = $by[$r['awb_number'] ?? ''] ?? null) && ($r['status'] ?? '') === 'success' && isset($r['latest_shipment_status_code'])) {
                    $before = $s->track_code;
                    self::moved($s, (int) $r['latest_shipment_status_code'], $r['latest_tracking_status'] ?? null, self::time($r['latest_event_date'] ?? null));
                    $n += (int) ($before !== (int) $r['latest_shipment_status_code']);
                }
            }
        }
        // Yang lain dah disemak. Baru beritahu tentang yang gagal.
        $bad && throw $bad;

        return $n;
    }

    /** EasyParcel bagi waktu Malaysia tanpa zon. */
    public static function time(mixed $t): ?Carbon
    {
        try {
            return is_string($t) && $t !== '' ? Carbon::parse($t, 'Asia/Kuala_Lumpur')->setTimezone(config('app.timezone')) : null;
        } catch (\Throwable) {
            return null;
        }
    }

    private static function kg(int $grams): float
    {
        return ceil($grams / 10) / 100;
    }

    private static function box(array $p): array
    {
        return ['length' => $p['length'], 'width' => $p['width'], 'height' => $p['height']];
    }

    private static function parcel(Order $o, string $service, array $from, Carbon $on): array
    {
        $person = fn (array $x) => ['name' => $x['name'], 'phone_number_country_code' => 'MY', 'phone_number' => Str::substr($x['phone'], 2), 'address_1' => $x['address'], 'postcode' => $x['postcode'], 'city' => $x['city'], 'country_code' => 'MY']
            + array_filter(['subdivision_code' => config('orderia.state_codes.'.$x['state'])]);
        $cod = self::cod($o);

        return ['reference' => "Order #$o->number", 'service_id' => $service, 'collection_date' => $on->toDateString(), 'weight' => self::kg(self::grams($o, $from))] + self::box($from) + [
            'item' => $o->items->map(fn ($i) => ['content' => trim("$i->name $i->variant"), 'weight' => self::kg($i->product->weight($from['grams'])), 'currency_code' => 'MYR', 'value' => max(1, $i->price) / 100, 'quantity' => $i->qty] + self::box($from))->all(),
            'sender' => $person($from), 'receiver' => $person($o->only(['name', 'phone', 'address', 'postcode', 'city', 'state'])),
            'feature' => ['sms_tracking' => false, 'email_tracking' => false, 'whatsapp_tracking' => false] + ($cod ? ['cod' => ['cod_amount' => $cod / 100, 'cod_currency' => 'MYR']] : [])];
    }

    private static function no(string $why): never
    {
        throw ValidationException::withMessages(['ship' => $why]);
    }
}
