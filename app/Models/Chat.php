<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use App\Support\Hours;
use App\Support\Market\Client;
use App\Support\Message\WaChat;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Satu perbualan dengan seorang pembeli, di satu kedai marketplace atau di nombor WhatsApp kedai. */
class Chat extends Model
{
    use BelongsToTeam;

    /** Jam menunggu sebelum dikira lewat, semasa kedai buka. */
    public const LATE = 8;

    /** Jam WhatsApp boleh dibalas selepas mesej terakhir pembeli. */
    public const OPEN = 24;

    protected $guarded = ['id'];

    protected $attributes = ['open' => true, 'unread' => 0];

    protected function casts(): array
    {
        return ['open' => 'boolean'] + array_fill_keys(['last_at', 'asked_at', 'waiting_at', 'read_at', 'done_at', 'given_at'], 'datetime');
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(MarketShop::class, 'market_shop_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Nombor mod cuba ialah '0', jadi jangan uji lajurnya terus. */
    public function byWa(): bool
    {
        return $this->wa !== null;
    }

    public function link(): BelongsTo
    {
        return $this->belongsTo(WhatsAppLink::class, 'wa', 'phone_id');
    }

    /** @return array{name:string,mark:string,color:string} */
    public function info(): array
    {
        return $this->byWa() ? config('orderia.channels.whatsapp') : $this->shop->info();
    }

    public function api(): Client|WaChat
    {
        return $this->byWa() ? new WaChat($this->link) : $this->shop->api();
    }

    public function works(): bool
    {
        return (bool) ($this->byWa() ? $this->link?->works() : $this->shop->works());
    }

    /** Boleh dijawab dengan ayat sendiri sekarang. */
    public function can(): bool
    {
        return $this->open && $this->works() && (! $this->byWa() || $this->until()?->isFuture());
    }

    /** Bila ini berubah, halaman perlu dibuka semula: ruang menulis dan kepala chat tak dilukis semula sendiri. */
    public function state(): string
    {
        return ($this->can() ? 'y' : 'n').$this->phone;
    }

    /** Bila WhatsApp tutup perbualan ni. */
    public function until(): ?Carbon
    {
        return $this->byWa() ? $this->asked_at?->copy()->addHours(self::OPEN) : null;
    }

    public function last(): BelongsTo
    {
        return $this->belongsTo(ChatMessage::class, 'last_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(ChatMessage::class)->orderBy('sent_at')->orderBy('id');
    }

    /** Kedai yang dah diputuskan tak boleh dibalas, jadi chatnya disorok. */
    public function scopeShown(Builder $q): void
    {
        $q->where(fn ($w) => $w->whereIn('chats.market_shop_id', MarketShop::open()->select('id'))->orWhereIn('chats.wa', WhatsAppLink::select('phone_id')));
    }

    public function scopeWaiting(Builder $q): void
    {
        $q->shown()->whereNotNull('waiting_at');
    }

    /** Berapa lama pembeli dah menunggu jawapan semasa kedai buka. */
    public function waited(Hours $h): ?string
    {
        $s = $this->waiting_at ? $h->secs($this->waiting_at->timestamp, now()->timestamp) : null;
        // Belum menunggu walau seminit pun, sebab kedai tutup sejak dia menulis.
        if ($s === 0 && ! $h->open()) {
            return __('Asked after hours');
        }
        $m = $s === null ? null : intdiv($s, 60);

        return match (true) {
            $m === null => null,
            $m < 60 => __('Waiting :t', ['t' => __(':n min', ['n' => max(1, $m)])]),
            // Dengan waktu kerja, sehari bukan lagi 24 jam, jadi jamnya disebut terus.
            $m < 1440 || $h->on => __('Waiting :t', ['t' => __(':n h', ['n' => intdiv($m, 60)])]),
            default => __('Waiting :t', ['t' => trans_choice('1 day|:n days', intdiv($m, 1440), ['n' => intdiv($m, 1440)])]),
        };
    }

    /** Marketplace kira kedai yang jawab dalam sehari, jadi yang ni perlu dijawab dulu. */
    public function late(Hours $h): bool
    {
        return $this->waiting_at && $h->secs($this->waiting_at->timestamp, now()->timestamp) > self::LATE * 3600;
    }

    /** Order pembeli ni: ikut id pembeli, dan nombor order yang disebut dalam chat. @return Collection<int,Order> */
    public function orders(int $max = 5): Collection
    {
        if ($this->byWa()) {
            // Nombor dari marketplace disembunyikan, jadi yang sepadan ialah order manual, agen dan kedai online.
            return Order::where(fn ($q) => $q->where('id', $this->order_id ?? 0)->when($this->phone, fn ($w) => $w->orWhere('phone', $this->phone)))->with(['items.product', 'shipment', 'warehouse'])->latest('created_at')->latest('id')->limit($max)->get();
        }
        $said = ChatMessage::where('chat_id', $this->id)->where('kind', 'order')->whereNotNull('ref')->latest('id')->limit(20)->pluck('ref')->unique()->values()->all();

        return Order::where('market_shop_id', $this->market_shop_id)
            ->where(fn ($q) => $q->whereIn('ext', $said)->when($this->buyer, fn ($w) => $w->orWhere('ext_buyer', $this->buyer))->when($this->order_id, fn ($w) => $w->orWhere('id', $this->order_id)))
            ->with('items.product')->latest('created_at')->latest('id')->limit($max)->get();
    }
}
