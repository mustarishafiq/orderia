<?php

namespace App\Support\Message;

use App\Models\Chat;
use App\Models\ChatMessage;
use App\Models\Team;
use App\Models\WhatsAppLink;
use App\Support\BuyerDesk;
use App\Support\Market\MarketError;
use App\Support\Photos;
use App\Support\Tenant;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Bahagian inbox yang bercakap dengan WhatsApp. Bentuknya sama dengan sambungan marketplace, jadi ChatDesk tak perlu bezakan. */
class WaChat
{
    /** Fail pembeli yang disimpan. Jenis dilihat dari isinya sendiri, bukan dari apa yang pengirim kata. */
    private const TYPES = ['audio/ogg' => 'ogg', 'application/ogg' => 'ogg', 'video/ogg' => 'ogg', 'audio/mpeg' => 'mp3', 'audio/aac' => 'aac', 'audio/x-hx-aac-adts' => 'aac', 'audio/amr' => 'amr', 'audio/x-m4a' => 'm4a', 'audio/mp4' => 'm4a',
        'video/mp4' => 'mp4', 'video/3gpp' => '3gp', 'application/pdf' => 'pdf'];

    public const FILE = '#^chats/\d+/[A-Za-z0-9]+\.[a-z0-9]{2,4}$#';

    /** Lebih besar dari ni tak disalin. Gambar, suara dan video WhatsApp paling besar 16 MB. */
    public const MB = 30;

    public function __construct(private WhatsAppLink $l) {}

    /** @return array{ext:string,chat:?string} */
    public function say(Chat $c, ChatMessage $m, string $what): array
    {
        if ($this->l->demo) {
            return ['ext' => "demo-$m->id", 'chat' => null];
        }

        return $this->ask(function () use ($c, $m, $what) {
            $lang = BuyerDesk::prefs(Team::find($c->team_id))['lang'];
            $body = match ($m->kind) {
                'image' => ['type' => 'image', 'image' => ['id' => WhatsApp::upload($this->l, $what)]],
                'ask' => ['type' => 'template', 'template' => WhatsApp::filled('ask', $lang, ['name' => $c->name, 'shop' => Team::find($c->team_id)->name, 'about' => (string) $m->ref])],
                // Pembeli tekan satu butang sahaja untuk kongsi nombornya.
                'phone' => ['type' => 'interactive', 'interactive' => ['type' => 'request_contact_info', 'body' => ['text' => $what], 'action' => ['name' => 'request_contact_info']]],
                default => ['type' => 'text', 'text' => ['body' => $what, 'preview_url' => true]],
            };

            return ['ext' => WhatsApp::post($this->l, ['recipient_type' => 'individual', $c->phone ? 'to' : 'recipient' => $c->phone ?: $c->ext, 'biz_opaque_callback_data' => "ch-$m->id"] + $body), 'chat' => null];
        });
    }

    public function readChat(Chat $c): void
    {
        $id = $this->l->demo ? null : ChatMessage::where('chat_id', $c->id)->where('from', 'buyer')->whereNotNull('ext')->latest('sent_at')->latest('id')->value('ext');
        $id && $this->ask(fn () => WhatsApp::post($this->l, ['status' => 'read', 'message_id' => $id]));
    }

    /** Ambil satu fail pembeli dari Meta dan simpan di server ni. */
    public function fetch(ChatMessage $m): void
    {
        $file = tempnam(sys_get_temp_dir(), 'wa');
        try {
            $this->ask(fn () => WhatsApp::download($this->l, $m->media, $file, self::MB));
            if (in_array($m->kind, ['image', 'sticker'], true)) {
                $m->update(['ref' => Photos::keep(file_get_contents($file)), 'media' => null]);

                return;
            }
            $m->update(self::store($file) + ['media' => null]);
        } finally {
            @unlink($file);
        }
    }

    /** @return array{ref:string,mime:string} */
    public static function store(string $file): array
    {
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file) ?: '';
        // Nota suara WhatsApp ialah ogg, yang kadang dikenali sebagai video.
        $mime = str_ends_with($mime, '/ogg') ? 'audio/ogg' : $mime;
        $ref = 'chats/'.app(Tenant::class)->id.'/'.Str::random(32).'.'.(self::TYPES[$mime] ?? 'bin');
        $in = fopen($file, 'rb');
        try {
            Storage::disk('local')->put($ref, $in) || throw new MarketError(__('The file could not be saved on this server.'));
        } finally {
            is_resource($in) && fclose($in);
        }

        return ['ref' => $ref, 'mime' => isset(self::TYPES[$mime]) ? $mime : 'application/octet-stream'];
    }

    private function ask(callable $do): mixed
    {
        try {
            return $do();
        } catch (SendFailed $e) {
            $e->dead && $this->l->update(['broken_at' => now()]);
            throw new MarketError($e->getMessage());
        }
    }
}
