<?php

namespace App\Support\Market;

use App\Models\Chat;
use App\Models\MarketShop;
use App\Models\Order;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Bahasa sama untuk semua marketplace. MarketDesk hanya kenal bentuk yang dipulangkan di sini.
 *
 * Status order: UNPAID, ON_HOLD (dah bayar, belum boleh disentuh), READY_TO_SHIP, RETRY_SHIP, PROCESSED (dah diatur),
 * IN_CANCEL (pembeli minta batal), SHIPPED, TO_CONFIRM_RECEIVE, COMPLETED, TO_RETURN dan CANCELLED.
 */
abstract class Client
{
    public const ALL = ['shopee' => Shopee::class, 'tiktok' => TikTok::class, 'lazada' => Lazada::class, 'shopify' => Shopify::class];

    /** Kunci dalam config orderia.channels dan services. */
    public const MARKET = '';

    /** Kedai sendiri, bukan marketplace: order jadi order biasa, dan courier dipilih di sini. */
    public const OWN = false;

    /** Chat pembeli boleh dibaca dan dijawab di sini. */
    public const CHAT = false;

    /** Jarak antara semakan caj, dalam saat. */
    public const FEE_GAP = 0;

    protected const POOL = 10;

    final public function __construct(protected MarketShop $shop)
    {
        if (! $shop->works()) {
            throw new MarketError(static::expired());
        }
    }

    public static function for(?MarketShop $s): self
    {
        return $s ? new (self::ALL[$s->market])($s) : throw new MarketError(__('This shop is no longer connected.'));
    }

    public static function title(): string
    {
        return config('orderia.channels.'.static::MARKET.'.name');
    }

    /** Mod cuba: kedai contoh dengan order rekaan. Tak pernah hidup di server sebenar. */
    public static function demo(): bool
    {
        return config('services.'.static::MARKET.'.demo') && ! app()->isProduction();
    }

    abstract public static function configured(): bool;

    abstract public static function loginUrl(string $state): string;

    /**
     * Tukar jawapan log masuk kepada kedai yang disambung.
     *
     * @param  Closure(string):void  $free  gagal kalau kedai tu milik syarikat lain
     * @return array<string,array> id kedai => medan MarketShop
     */
    abstract public static function connect(string $code, array $query, Closure $free): array;

    /** Minta marketplace hantar berita. Gagal pun tak apa, sebab pusingan berjadual tetap jalan. */
    public function listen(): void {}

    /** @return array{0:array<int,string>,1:?string} nombor order dan penanda halaman seterusnya */
    abstract public function orders(string $field, int $from, int $to, ?string $status, string $cursor = ''): array;

    /** Semua order yang menunggu jawapan batal. Kosong (null) kalau perubahannya memang nampak dalam orders(). */
    public function asking(): ?array
    {
        return null;
    }

    /**
     * @param  array<int,string>  $sn  paling banyak 50
     * @return array<int,array> lihat order() bagi setiap marketplace
     */
    abstract public function details(array $sn): array;

    /** @return array{0:array<int,string>,1:?string} id iklan dan penanda halaman seterusnya */
    abstract public function items(string $cursor): array;

    /** @return array<int,array{item_id:int|string,model_id:int|string,name:mixed,variant:mixed,sku:mixed,photo:mixed,price:int,stock:int,grams:int}> */
    abstract public function products(array $ids): array;

    /** @param array<int,Collection> $sets Listing bagi satu iklan. @return array<int,array<int,string>|string> id variasi => sebab gagal, atau sebab semua gagal */
    abstract public function stock(array $sets): array;

    /**
     * Cara serah parcel. Nilai dalam slots, any dan drop ialah isi permintaan ship() marketplace tu sendiri.
     *
     * @param  Collection<int,Order>  $orders  kunci id order
     * @return array<int,array{pickup:?array{slots:array<string,array>,any:?array},drop:array|false,fixed:bool,why:?string}> fixed bermaksud marketplace yang tentukan cara
     */
    abstract public function ways(Collection $orders): array;

    /** @param Collection<int,Order> $orders @param array<int,array> $send @return array<int,?string> id order => sebab gagal */
    abstract public function ship(Collection $orders, array $send): array;

    /** @return array<int,string> id order => nombor tracking */
    abstract public function tracking(Collection $orders): array;

    /** @return array{0:array<int,string>,1:array<int,string>} fail PDF dan nombor order yang gagal */
    abstract public function labels(Collection $orders): array;

    /** Sebab yang marketplace terima. @return array<string,string> */
    abstract public static function reasons(Order $o): array;

    abstract public function cancel(Order $o, string $why, Collection $listings): void;

    abstract public function answerCancel(Order $o, bool $yes): void;

    /** @return array<string,int> nombor order => duit yang penjual terima, dalam sen */
    abstract public function payouts(array $sn): array;

    /**
     * Satu halaman perbualan, yang terbaru dulu.
     *
     * @return array{0:array<int,array{ext:string,buyer:?string,name:mixed,photo:mixed,at:int,unread:int,last:?string,open:bool}>,1:?string} dan penanda halaman seterusnya
     */
    public function chats(string $cursor = ''): array
    {
        return [[], null];
    }

    /**
     * Satu halaman mesej, yang terbaru dulu. from: buyer, shop, auto atau system. kind: text, image, video, sticker, order, product, gone atau other.
     *
     * @return array{0:array<int,array{ext:string,from:string,kind:string,text:mixed,url:mixed,ref:mixed,at:int,why:mixed}>,1:?string}
     */
    public function chatMessages(Chat $c, string $cursor = ''): array
    {
        return [[], null];
    }

    /** Hantar text, image (isi fail JPG) atau order (nombor order). @return array{ext:string,chat:?string,url:?string} */
    public function say(Chat $c, string $kind, string $what): array
    {
        throw new MarketError(__('Chat is not available for :m.', ['m' => static::title()]));
    }

    public function readChat(Chat $c): void {}

    /** Mulakan chat daripada satu order. ext kosong bermaksud chat wujud selepas mesej pertama. @return array{ext:?string,buyer:?string} */
    public function openChat(Order $o): array
    {
        throw new MarketError(__('Chat is not available for :m.', ['m' => static::title()]));
    }

    /** Bentuk satu mesej, dengan medan yang tiada diisi kosong. */
    protected static function note(array $d): array
    {
        return $d + ['text' => null, 'url' => null, 'ref' => null, 'why' => null];
    }

    /** Medan pertama yang ada. Nama medan dalam isi chat tak sama antara jenis mesej. */
    protected static function any(array $d, string ...$keys): mixed
    {
        foreach ($keys as $k) {
            if (isset($d[$k]) && is_scalar($d[$k]) && $d[$k] !== '') {
                return $d[$k];
            }
        }

        return null;
    }

    /** Masa dalam saat, milisaat, mikrosaat atau nanosaat. */
    protected static function secs(mixed $t): int
    {
        $t = is_numeric($t) ? (int) $t : 0;
        while ($t > 99_999_999_999) {
            $t = intdiv($t, 1000);
        }

        return $t;
    }

    /** @return array<int|string,array|string|false> false bermaksud token ditolak */
    abstract protected function send(string $method, string $path, array $part, int $wait): array;

    abstract protected function pretend(string $path, array $data): array;

    /** Tukar token. $refused dipanggil bila marketplace kata token lama dah mati. */
    abstract protected function renew(Closure $refused): array;

    /** Rujukan luaran yang tak sah tak patut sampai ke pangkalan data. */
    protected static function text(mixed $v, int $max): ?string
    {
        $v = is_scalar($v) ? trim((string) $v) : '';

        return $v === '' ? null : Str::limit($v, $max - 3);
    }

    protected function call(string $method, string $path, array $data = [], int $wait = 20): array
    {
        $r = $this->many($method, $path, [$data], $wait)[0];

        return is_array($r) ? $r : throw new MarketError($r);
    }

    /** Banyak permintaan serentak. @return array<int|string,array|string> jawapan, atau sebab gagal */
    protected function many(string $method, string $path, array $of, int $wait = 20): array
    {
        $out = [];
        foreach (array_chunk($of, self::POOL, true) as $part) {
            if ($this->shop->demo) {
                app()->isProduction() && throw new MarketError(static::expired());
                $out += array_map(fn ($d) => $this->pretend($path, $d), $part);

                continue;
            }
            $got = $this->send($method, $path, $part, $wait);
            if ($dead = array_filter($got, fn ($x) => $x === false)) {
                $this->fresh($this->shop->access_token);
                $got = array_replace($got, $this->send($method, $path, array_intersect_key($part, $dead), $wait));
                in_array(false, $got, true) && $this->giveUp();
            }
            $out += $got;
        }

        return $out;
    }

    /** Token yang masih hidup. $dead ialah token yang baru ditolak. Token pembaharuan hanya boleh dipakai sekali, jadi satu proses sahaja boleh menukarnya. */
    protected function fresh(?string $dead = null): string
    {
        $ok = fn () => $this->shop->access_token && $this->shop->access_token !== $dead && $this->shop->expires_at?->gt(now()->addMinutes(3));
        if (! $ok()) {
            try {
                // Satu log masuk boleh membuka beberapa kedai dengan token yang sama.
                Cache::lock('market-token-'.static::MARKET.'-'.$this->shop->team_id, 40)->block(20, function () use ($ok) {
                    $this->shop->refresh();
                    if (! $ok()) {
                        $old = $this->shop->refresh_token ?: $this->giveUp();
                        $new = $this->renew(fn () => $this->giveUp());
                        MarketShop::where('market', static::MARKET)->whereNotNull('claim')->get()->filter(fn ($s) => $s->refresh_token === $old)->each->update($new);
                        $this->shop->refresh();
                    }
                });
            } catch (LockTimeoutException) {
                throw new MarketError(static::silent());
            }
        }

        return $this->shop->access_token;
    }

    protected function giveUp(): never
    {
        $this->shop->update(['broken_at' => now()]);
        throw new MarketError(static::expired());
    }

    /** Alamat fail datang daripada marketplace, tapi server ni tetap tak patut buka alamat dalaman. */
    protected static function safe(string $url): bool
    {
        $u = parse_url($url);
        $h = strtolower($u['host'] ?? '');

        return ($u['scheme'] ?? '') === 'https' && ! isset($u['user']) && ! isset($u['port']) && preg_match('/^([a-z0-9-]+\.)+[a-z][a-z0-9-]+$/', $h) && ! preg_match('/\.(local|internal|localhost|lan|home|corp)$/', $h);
    }

    /** Fail PDF daripada beberapa alamat serentak. Token kedai tak dihantar. @return array<int|string,string> yang berjaya sahaja */
    protected static function download(array $url): array
    {
        $out = [];
        foreach (array_chunk($url, self::POOL, true) as $part) {
            $got = Http::pool(fn (Pool $p) => array_map(fn ($k, $u) => $p->as("p$k")->withoutRedirecting()->connectTimeout(8)->timeout(40)->get($u), array_keys($part), $part));
            foreach (array_keys($part) as $k) {
                ($file = self::pdf($got["p$k"] ?? null)) && $out[$k] = $file;
            }
        }

        return $out;
    }

    protected static function pdf(mixed $r): ?string
    {
        return $r instanceof Response && $r->successful() && strlen($r->body()) < 20_000_000 && str_starts_with($r->body(), '%PDF') ? $r->body() : null;
    }

    protected static function silent(): string
    {
        return __(':m did not answer. Try again in a moment.', ['m' => static::title()]);
    }

    protected static function busy(): string
    {
        return __('Too many requests to :m. Try again in a minute.', ['m' => static::title()]);
    }

    protected static function expired(): string
    {
        return __('The :m connection has expired. Ask an admin to connect it again.', ['m' => static::title()]);
    }

    protected static function refusedLogin(): MarketError
    {
        return new MarketError(__(':m refused the connection. Try connecting again.', ['m' => static::title()]));
    }

    protected static function said(string $why): string
    {
        return __(':m: :why', ['m' => static::title(), 'why' => Str::limit($why, 220)]);
    }
}
