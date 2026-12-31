<?php

namespace App\Support;

use App\Models\Chat;
use App\Models\ChatMessage;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/** Siapa urus chat mana, supaya dua orang tak jawab pembeli yang sama. */
class ChatShare
{
    /** Saat selepas halaman terakhir dibaca sebelum staf dikira dah tutup chat tu. Halaman dibaca setiap 8 saat. */
    private const HERE = 20;

    /** Staf yang boleh jawab chat. @return Collection<int,User> ikut id */
    public static function staff(): Collection
    {
        return User::ours()->where('active', true)->whereIn('role', ['admin', 'sales'])->orderBy('name')->get()->keyBy('id')->toBase();
    }

    /** Beri chat kepada seseorang, atau lepaskan. $by kosong bermaksud dibahagi sendiri. */
    public static function give(Chat $c, ?User $to, ?User $by): void
    {
        if ($c->user_id === $to?->id) {
            return;
        }
        $c->update(['user_id' => $to?->id, 'given_at' => $to && $to->id !== $by?->id ? now() : null]);
        $by && ChatMessage::create(['chat_id' => $c->id, 'user_id' => $by->id, 'from' => 'system', 'kind' => 'give', 'ref' => $to?->id, 'sent_at' => now()]);
    }

    /** Yang menjawab dulu terus memegang. Dibuat dalam satu langkah supaya dua orang tak sama-sama dapat. */
    public static function take(Chat $c, User $by): void
    {
        Chat::whereKey($c->id)->whereNull('user_id')->update(['user_id' => $by->id]) && $c->refresh();
    }

    /** Bahagi chat yang belum dipegang kepada staf pilihan yang paling sikit kerjanya. */
    public static function share(Chat $c): void
    {
        if ($c->user_id || ! $c->waiting_at || ! ($ids = self::picked(Team::find($c->team_id)))) {
            return;
        }
        $staff = self::staff()->only($ids);
        if ($staff->isEmpty()) {
            return;
        }
        $count = fn ($q) => $q->whereIn('user_id', $staff->keys())->toBase()->selectRaw('user_id, count(*) as n')->groupBy('user_id')->pluck('n', 'user_id');
        [$wait, $all] = [$count(Chat::waiting()), $count(Chat::query())];
        self::give($c, $staff->sortBy(fn ($u) => [$wait[$u->id] ?? 0, $all[$u->id] ?? 0, $u->id])->first(), null);
    }

    /** @return list<int> */
    public static function picked(Team $t): array
    {
        return array_map('intval', $t->settings['chat_staff'] ?? []);
    }

    /** Chat menunggu yang dipegang setiap orang. Kunci 0 untuk yang tiada pemegang. @return Collection<int,int> */
    public static function load(): Collection
    {
        return Chat::waiting()->toBase()->selectRaw('coalesce(user_id, 0) as u, count(*) as n')->groupBy('u')->pluck('n', 'u');
    }

    /** Catat yang $me sedang buka chat ni. @return Collection<int,User> orang lain yang turut membukanya */
    public static function here(Chat $c, User $me, Collection $staff): Collection
    {
        $k = fn (int $id) => "chat-buka-$c->id-$id";
        Cache::put($k($me->id), 1, self::HERE);
        $rest = $staff->except($me->id);

        return $rest->isEmpty() ? $rest : $rest->filter(fn ($u) => Cache::has($k($u->id)));
    }
}
