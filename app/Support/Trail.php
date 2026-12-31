<?php

namespace App\Support;

use App\Models;
use App\Models\Activity;
use App\Models\PushDevice;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;

/**
 * Menulis log aktiviti.
 *
 * Perubahan ditangkap daripada model sendiri, jadi borang baru tak perlu ingat untuk menulis log.
 * Hanya perbuatan orang yang log masuk direkod, bukan kerja automatik. Rahsia, nombor akaun dan maklumat
 * pelanggan hanya disebut sebagai "ditukar"; nilainya tak pernah disalin ke sini.
 */
class Trail
{
    /** Berapa lama disimpan. */
    public const MONTHS = 24;

    /** model => [kumpulan, jenis, medan => bentuk]. "hide" bermaksud nilai tak ditunjuk. */
    private const WATCH = [
        Models\Product::class => ['product', 'product', ['name' => 'text', 'variant' => 'text', 'sku' => 'text', 'barcode' => 'text', 'price' => 'rm', 'cost' => 'rm', 'low_at' => 'int', 'grams' => 'gram', 'category' => 'text', 'about' => 'hide', 'photo' => 'hide', 'active' => 'bool', 'shop' => 'bool', 'com' => 'rate']],
        Models\Promo::class => ['product', 'promo', ['name' => 'text', 'off' => 'off', 'everything' => 'bool', 'starts_on' => 'date', 'ends_on' => 'date', 'active' => 'bool']],
        Models\Coupon::class => ['product', 'coupon', ['code' => 'text', 'off' => 'off', 'max_off' => 'rm', 'min_spend' => 'rm', 'starts_on' => 'date', 'ends_on' => 'date', 'max_uses' => 'int', 'per_buyer' => 'int', 'active' => 'bool']],
        Models\Review::class => ['product', 'review', ['shown' => 'bool', 'reply' => 'hide']],
        Models\Customer::class => ['order', 'customer', ['name' => 'hide', 'phone' => 'hide', 'email' => 'hide', 'address' => 'hide', 'postcode' => 'hide', 'city' => 'hide', 'state' => 'hide', 'note' => 'hide']],
        Models\Purchase::class => ['stock', 'purchase', ['status' => 'stage', 'total' => 'rm', 'shipping' => 'rm', 'paid' => 'rm', 'expect_on' => 'date', 'note' => 'hide']],
        Models\Transfer::class => ['stock', 'transfer', ['status' => 'stage']],
        Models\Warehouse::class => ['stock', 'warehouse', ['name' => 'text', 'contact' => 'hide', 'phone' => 'hide', 'address' => 'hide', 'postcode' => 'hide', 'city' => 'hide', 'state' => 'hide', 'active' => 'bool']],
        Models\Supplier::class => ['stock', 'supplier', ['name' => 'text', 'contact' => 'hide', 'phone' => 'hide', 'email' => 'hide', 'address' => 'hide', 'note' => 'hide', 'lead_days' => 'int', 'active' => 'bool']],
        Models\CodPayout::class => ['money', 'cod', []],
        Models\CommissionPayout::class => ['money', 'payout', []],
        Models\Seller::class => ['money', 'seller', ['name' => 'text', 'phone' => 'hide', 'bank' => 'hide', 'account' => 'hide', 'com' => 'rate', 'active' => 'bool']],
        Models\TillShift::class => ['money', 'shift', ['expected' => 'rm', 'counted' => 'rm']],
        Models\TillMove::class => ['money', 'cash', []],
        User::class => ['access', 'user', ['name' => 'text', 'role' => 'role', 'email' => 'hide', 'password' => 'hide', 'invite_hash' => 'hide', 'warehouse_id' => 'hide', 'active' => 'bool']],
        Models\Import::class => ['access', 'import', []],
        Models\Team::class => ['setting', 'team', ['name' => 'text', 'phone' => 'text', 'address' => 'hide', 'commission' => 'rate', 'couriers' => 'hide', 'receipt' => 'hide', 'pickup' => 'hide', 'messages' => 'hide', 'auto' => 'hide', 'chat_staff' => 'hide', 'hours' => 'hide', 'points' => 'hide', 'two' => 'bool']],
        Models\CourierRule::class => ['setting', 'rule', ['courier' => 'courier', 'states' => 'hide', 'pays' => 'hide', 'channels' => 'hide', 'min_grams' => 'gram', 'max_grams' => 'gram', 'min_total' => 'rm', 'max_total' => 'rm', 'active' => 'bool']],
        Models\Shopfront::class => ['setting', 'shopfront', ['slug' => 'text', 'open' => 'bool', 'intro' => 'hide', 'banner' => 'hide', 'cod' => 'bool', 'bank' => 'bool', 'online' => 'bool', 'bank_name' => 'hide', 'bank_account' => 'hide', 'bank_holder' => 'hide', 'deliver' => 'bool', 'pickup' => 'bool', 'reviews' => 'bool', 'baskets' => 'bool', 'waits' => 'bool']],
        Models\MarketShop::class => ['setting', 'market', ['push_stock' => 'bool', 'warehouse_id' => 'hide', 'place' => 'hide', 'tell' => 'bool']],
        Models\CourierLink::class => ['setting', 'courier', []],
        Models\WhatsAppLink::class => ['setting', 'whatsapp', []],
        Models\GatewayLink::class => ['setting', 'gateway', ['kind' => 'text', 'account' => 'hide', 'secret' => 'hide', 'hours' => 'int']],
        Models\ApiKey::class => ['setting', 'apikey', ['name' => 'text', 'write' => 'bool']],
        Models\Hook::class => ['setting', 'hook', ['url' => 'text', 'events' => 'hide', 'secret' => 'hide', 'active' => 'bool']],
        Models\InvoiceLink::class => ['setting', 'einvoice', ['name' => 'hide', 'tin' => 'hide', 'id_no' => 'hide', 'sst' => 'hide', 'msic' => 'text', 'address' => 'hide', 'phone' => 'hide', 'email' => 'hide', 'auto' => 'bool', 'ask' => 'bool', 'ask_auto' => 'bool']],
    ];

    /** Dua lajur yang hanya bermakna bersama. */
    private const PAIRS = ['com' => ['com_kind', 'com_value'], 'off' => ['off_kind', 'off_value']];

    /** Pelanggan turut berubah setiap kali order dibuat, dan itu dah ada dalam rekod order. */
    private const ONLY = ['customer' => 'customers.update'];

    public static function listen(): void
    {
        foreach (self::WATCH as $class => $w) {
            foreach (['created', 'updated', 'deleted'] as $e) {
                Event::listen("eloquent.$e: $class", function (Model $m) use ($e, $w) {
                    try {
                        self::seen($m, $e, ...$w);
                    } catch (\Throwable $x) {
                        // Log yang gagal tak patut menggagalkan kerja orang.
                        app()->runningUnitTests() ? throw $x : report($x);
                    }
                });
            }
        }
    }

    private static function seen(Model $m, string $event, string $area, string $type, array $fields): void
    {
        $by = app(Tenant::class)->by;
        if (! $by || ($m->team_id ?? $by->team_id) !== $by->team_id || (isset(self::ONLY[$type]) && ! request()->routeIs(self::ONLY[$type]))) {
            return;
        }
        if ($type === 'team' && $m->id !== $by->team_id) {
            return;
        }
        $changes = $event === 'updated' ? self::diff($m, $fields) : [];
        $kind = self::kind($m, $event, $type);
        if (! $kind || ($kind === 'updated' && ! $changes)) {
            return;
        }
        if ($type === 'cash') {
            $changes = ['amount' => [null, $m->amount]];
        } elseif ($type === 'cod') {
            $changes = ['received' => [null, $m->received]];
        } elseif ($type === 'payout') {
            $changes = ['amount' => [null, $m->amount + $m->extra]];
        }
        self::write($by, $area, $type, $kind, $m->id, self::name($m, $type), $changes);
    }

    /** Perkara yang tak datang daripada satu model. */
    public static function note(string $area, string $type, string $kind, ?Model $on = null, ?string $name = null, array $changes = []): void
    {
        ($by = app(Tenant::class)->by) && self::write($by, $area, $type, $kind, $on?->getKey(), $name ?? ($on ? self::name($on, $type) : null), $changes);
    }

    /** Log masuk berlaku sebelum syarikat ditetapkan. */
    public static function login(User $u, Request $r, string $kind = 'login'): void
    {
        self::write($u, 'access', 'login', $kind, $u->id, PushDevice::nameFrom($r), [], $r->ip());
    }

    private static function write(User $by, string $area, string $type, string $kind, ?int $id, ?string $name, array $changes = [], ?string $ip = null): void
    {
        Activity::create(['team_id' => $by->team_id, 'user_id' => $by->id, 'area' => $area, 'type' => $type, 'kind' => $kind, 'subject_id' => $id, 'name' => $name === null ? null : Str::limit($name, 180), 'changes' => $changes ?: null, 'ip' => $ip]);
    }

    private static function kind(Model $m, string $event, string $type): ?string
    {
        if ($event === 'updated') {
            return match (true) {
                $type === 'market' && $m->wasChanged('claim') => $m->claim ? 'on' : 'off',
                $type === 'gateway' && $m->wasChanged('ended_at') => 'off',
                $type === 'einvoice' && $m->wasChanged('mode') => $m->mode ? 'on' : 'off',
                $type === 'shift' => $m->wasChanged('closed_at') ? 'closed' : null,
                $type === 'import' => $m->wasChanged('undone_at') ? 'undone' : ($m->wasChanged('done_at') ? 'done' : null),
                $type === 'user' && $m->wasRecentlyCreated => null,
                default => 'updated',
            };
        }

        return match ($type) {
            'market', 'courier', 'whatsapp', 'gateway' => $event === 'created' ? 'on' : 'off',
            'einvoice' => $m->mode ? 'on' : null,
            'cash' => $event === 'created' && $m->kind !== 'refund' ? $m->kind : null,
            'import' => null,
            default => $event,
        };
    }

    /** @return array<string,array{mixed,mixed}|null> */
    private static function diff(Model $m, array $fields): array
    {
        $out = [];
        $old = $m->getOriginal();
        $plain = fn ($v) => $v instanceof \DateTimeInterface ? $v->format('Y-m-d') : $v;
        foreach ($fields as $f => $as) {
            if ($m instanceof Models\Team && ! array_key_exists($f, $m->getAttributes())) {
                [$a, $b] = [$old['settings'][$f] ?? null, $m->settings[$f] ?? null];
                // Rate biasa disimpan sebagai pasangan, sama seperti lajur produk dan penjual.
                $as === 'rate' && [$a, $b] = array_map(fn ($x) => $x ? [$x['com_kind'], $x['com_value']] : null, [$a, $b]);
            } elseif (isset(self::PAIRS[$f])) {
                [$x, $y] = self::PAIRS[$f];
                [$a, $b] = [isset($old[$x]) ? [$old[$x], $old[$y]] : null, $m->$x ? [$m->$x, $m->$y] : null];
            } else {
                if (! $m->wasChanged($f)) {
                    continue;
                }
                [$a, $b] = [$plain($old[$f] ?? null), $plain($m->$f)];
            }
            // Susunan kunci dalam tetapan boleh berubah tanpa mengubah maknanya.
            if ($a != $b || ($a === null) !== ($b === null)) {
                $out[$f] = $as === 'hide' ? null : [$a, $b];
            }
        }

        return $out;
    }

    private static function name(Model $m, string $type): ?string
    {
        return match ($type) {
            'product', 'tier' => trim("$m->name $m->variant"),
            'coupon' => $m->code,
            'review' => $m->product?->name,
            'purchase', 'transfer' => $m->code(),
            'cod' => config("orderia.couriers.$m->courier.name"),
            'payout' => Models\Seller::find($m->seller_id)?->name,
            'cash' => $m->note,
            'shift', 'team', 'einvoice', 'whatsapp', 'courier', 'shopfront' => null,
            'rule' => $m->text(),
            'gateway' => $m->name(),
            // Untuk akaun sendiri, nama dah ada pada baris log.
            'two' => $m->is(app(Tenant::class)->by) ? null : $m->name,
            default => $m->name,
        };
    }

    public static function prune(): int
    {
        return Activity::withoutGlobalScope('team')->where('created_at', '<', Carbon::now()->subMonths(self::MONTHS))->delete();
    }

    // ---------- untuk dibaca ----------

    /** @return array<string,array{string,string,string}> nama, ikon, warna */
    public static function areas(): array
    {
        return [
            'order' => [__('Orders and customers'), 'order', 'ka'], 'product' => [__('Products and prices'), 'tag', 'kb'], 'stock' => [__('Stock and purchases'), 'kotak', 'kc'],
            'money' => [__('Money'), 'duit', 'kg'], 'access' => [__('Staff and access'), 'orang', 'kc'], 'setting' => [__('Settings and connections'), 'tetapan', 'ka'],
        ];
    }

    public static function title(string $type, string $kind): string
    {
        $own = [
            'login.login' => __('Logged in'), 'login.backup' => __('Logged in with a backup code'), 'login.paused' => __('Login paused after wrong codes'), 'two.on' => __('Two-step login turned on'), 'two.off' => __('Two-step login turned off'), 'two.codes' => __('New backup codes made'), 'login.reset' => __('Reset the password'), 'login.joined' => __('Set up their account'), 'export.export' => __('Downloaded data'),
            'market.on' => __('Marketplace connected'), 'market.off' => __('Marketplace disconnected'), 'courier.on' => __('EasyParcel connected'), 'courier.off' => __('EasyParcel disconnected'),
            'whatsapp.on' => __('WhatsApp connected'), 'whatsapp.off' => __('WhatsApp disconnected'), 'gateway.on' => __('Online payment connected'), 'gateway.off' => __('Online payment disconnected'),
            'einvoice.on' => __('e-Invoice connected'), 'einvoice.off' => __('e-Invoice disconnected'),
            'shift.created' => __('Counter opened'), 'shift.closed' => __('Counter closed'), 'cash.in' => __('Cash put in'), 'cash.out' => __('Cash taken out'),
            'cod.created' => __('COD money recorded'), 'cod.deleted' => __('COD payment undone'), 'payout.created' => __('Commission paid'), 'payout.deleted' => __('Commission payment undone'),
            'import.done' => __('Imported from Excel'), 'import.undone' => __('Import undone'), 'product.shown' => __('All products shown in the online shop'), 'product.hidden' => __('All products hidden from the online shop'),
        ]["$type.$kind"] ?? null;
        if ($own) {
            return $own;
        }
        $t = [
            'product' => __('Product'), 'promo' => __('Promotion'), 'coupon' => __('Discount code'), 'review' => __('Review'), 'tier' => __('Wholesale price'), 'customer' => __('Customer'), 'purchase' => __('Purchase'), 'transfer' => __('Stock transfer'),
            'warehouse' => __('Warehouse'), 'supplier' => __('Supplier'), 'seller' => __('Commission seller'), 'user' => __('Staff'), 'team' => __('Shop settings'), 'rule' => __('Courier rule'), 'shopfront' => __('Online shop'),
            'market' => __('Marketplace'), 'apikey' => __('API key'), 'hook' => __('Webhook'), 'gateway' => __('Online payment'), 'einvoice' => __('e-Invoice'),
        ][$type] ?? $type;

        return match ($kind) {
            'created' => __(':t added', ['t' => $t]),
            'deleted' => __(':t deleted', ['t' => $t]),
            default => __(':t changed', ['t' => $t]),
        };
    }

    /** Nama untuk ditunjuk. Muat turun menyimpan nama laluan supaya boleh diterjemah. */
    public static function label(Activity $a): ?string
    {
        return $a->type !== 'export' ? $a->name : ['backup' => __('Backup of the whole system'), 'all' => __('All shop data'), 'orders.csv' => __('Orders'), 'payments.csv' => __('Online payments'), 'commission.csv' => __('Commission'), 'commission.orders' => __('Commission'), 'reports.csv' => __('Reports')][$a->name] ?? $a->name;
    }

    /** Medan yang berubah, sedia untuk dipapar. @return list<array{label:string,old:?string,new:?string}> */
    public static function lines(Activity $a): array
    {
        $as = collect(self::WATCH)->firstWhere(1, $a->type)[2] ?? [];
        $out = [];
        foreach ($a->changes ?? [] as $f => $v) {
            $show = fn ($x) => self::show($a->type, $f === 'tiers' ? 'tiers' : ($as[$f] ?? 'rm'), $x);
            $out[] = ['label' => self::field($a->type, $f), 'old' => $v ? $show($v[0]) : null, 'new' => $v ? ($show($v[1]) ?? __('Empty')) : null];
        }

        return $out;
    }

    private static function field(string $type, string $f): string
    {
        return ["$type.$f" => null, 'user.name' => __('Name'), 'team.name' => __('Shop name'), 'team.hours' => __('Opening hours'), 'shopfront.bank' => __('Bank transfer'), 'shopfront.pickup' => __('Self pickup')]["$type.$f"] ?? [
            'name' => __('Name'), 'variant' => __('Variant'), 'sku' => __('SKU'), 'barcode' => __('Barcode'), 'price' => __('Price'), 'cost' => __('Cost'), 'low_at' => __('Low stock warning'), 'grams' => __('Weight'), 'category' => __('Category'), 'about' => __('Description'), 'photo' => __('Photo'),
            'active' => __('Active'), 'shop' => __('In the online shop'), 'com' => __('Commission'), 'commission' => __('Commission'), 'off' => __('Discount'), 'everything' => __('All products'), 'starts_on' => __('Starts'), 'ends_on' => __('Ends'),
            'code' => __('Code'), 'max_off' => __('Highest discount'), 'min_spend' => __('Minimum spend'), 'max_uses' => __('Usage limit'), 'per_buyer' => __('Limit per buyer'), 'tiers' => __('Price'),
            'phone' => __('Phone'), 'email' => __('Email'), 'address' => __('Address'), 'postcode' => __('Postcode'), 'city' => __('City'), 'state' => __('State'), 'note' => __('Note'), 'contact' => __('Contact person'),
            'status' => __('Status'), 'total' => __('Total'), 'shipping' => __('Shipping'), 'paid' => __('Paid'), 'expect_on' => __('Expected'), 'lead_days' => __('Delivery days'),
            'bank' => __('Bank'), 'account' => __('Account'), 'expected' => __('Should have'), 'counted' => __('Counted'), 'amount' => __('Amount'), 'received' => __('Received'),
            'role' => __('Role'), 'password' => __('Password'), 'invite_hash' => __('Invite link'), 'warehouse_id' => __('Warehouse'),
            'couriers' => __('Couriers and fees'), 'receipt' => __('Receipt note'), 'pickup' => __('Parcel size'), 'messages' => __('Buyer messages'), 'auto' => __('Automation'), 'chat_staff' => __('Who gets new chats'), 'two' => __('Two-step login required'), 'points' => __('Reward points'),
            'courier' => __('Courier'), 'states' => __('States'), 'pays' => __('Payment'), 'channels' => __('Channel'), 'min_grams' => __('Weight from'), 'max_grams' => __('Weight up to'), 'min_total' => __('Total from'), 'max_total' => __('Total up to'),
            'slug' => __('Shop link'), 'open' => __('Open'), 'reviews' => __('Reviews'), 'baskets' => __('Cart reminders'), 'waits' => __('Back in stock requests'), 'shown' => __('In the online shop'), 'reply' => __('Reply'), 'intro' => __('Introduction'), 'banner' => __('Banner'), 'cod' => __('COD'), 'online' => __('Online payment'), 'bank_name' => __('Bank'), 'bank_account' => __('Bank account'), 'bank_holder' => __('Account holder'), 'deliver' => __('Delivery'),
            'write' => __('Can make changes'), 'url' => __('Address'), 'events' => __('Events'), 'push_stock' => __('Send stock'), 'place' => __('Shopify location'), 'tell' => __('Orderia messages buyers'), 'kind' => __('Provider'), 'secret' => __('Secret key'), 'hours' => __('Payment time limit (hours)'),
            'tin' => __('TIN'), 'id_no' => __('Registration number'), 'sst' => __('SST number'), 'msic' => __('MSIC code'), 'ask' => __('Buyer requests'), 'ask_auto' => __('Issue requests automatically'),
        ][$f] ?? $f;
    }

    private static function show(string $type, string $as, mixed $v): ?string
    {
        if ($v === null || $v === '') {
            return null;
        }

        return match ($as) {
            'rm' => rm((int) $v),
            'int' => number_format((int) $v),
            'gram' => number_format((int) $v).' g',
            'bool' => $v ? __('Yes') : __('No'),
            'date' => tarikh(Carbon::parse($v)),
            'role' => (new User(['role' => $v]))->roleName(),
            'courier' => __(config("orderia.couriers.$v.name") ?? $v),
            'rate' => Commission::say((object) ['com_kind' => $v[0], 'com_value' => $v[1]]),
            'off' => $v[0] === 'percent' ? rtrim(rtrim(number_format($v[1] / 100, 2, '.', ''), '0'), '.').'%' : rm((int) $v[1]),
            'stage' => $type === 'transfer' ? (new Models\Transfer(['status' => $v]))->stage()[0] : (new Models\Purchase(['status' => $v]))->stage()[0],
            'tiers' => $v ? implode(', ', array_map(fn ($x) => __(':rm from :n units', ['n' => $x[0], 'rm' => rm($x[1])]), $v)) : null,
            default => (string) $v,
        };
    }

    /** Halaman tempat perkara tu berada sekarang. */
    public static function url(Activity $a): ?string
    {
        if ($a->kind === 'deleted' || ! $a->subject_id) {
            return null;
        }

        return match ($a->type) {
            'product' => route('activity', ['on' => "product.$a->subject_id"]),
            'tier' => route('wholesale.edit', $a->subject_id),
            'customer' => route('customers.show', $a->subject_id),
            'purchase' => route('purchases.show', $a->subject_id),
            'transfer' => route('transfers.show', $a->subject_id),
            'seller' => route('commission.show', $a->subject_id),
            'cod' => route('cod.show', $a->subject_id),
            'payout' => route('commission.payment', $a->subject_id),
            'shift' => route('counter.shift', $a->subject_id),
            'user' => route('settings').'#staff',
            'review' => route('reviews'),
            'promo', 'coupon' => route('promotions'),
            'supplier' => route('suppliers'),
            'market' => route('market'),
            'apikey', 'hook' => route('developer'),
            default => null,
        };
    }
}
