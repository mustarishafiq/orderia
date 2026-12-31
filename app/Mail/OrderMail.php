<?php

namespace App\Mail;

use App\Models\Message;
use App\Models\Team;
use App\Support\Message\BuyerText;
use App\Support\ReviewDesk;
use App\Support\ShopDesk;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Email berita order. Nama pengirim ialah nama kedai, dan balasan pergi terus kepada kedai. */
class OrderMail extends Mailable
{
    public string $title;

    public string $text;

    public string $lang;

    /** Butang dalam email: teks dan alamat. */
    public ?array $go = null;

    public function __construct(public Message $m, public Team $team, private ?string $reply = null)
    {
        $this->lang = $m->data['lang'];
        [$this->title, $this->text] = BuyerText::fill($m->kind, $this->lang, $m->data['v']);
        $link = in_array($m->kind, BuyerText::TAX, true) ? (string) ($m->data['v']['link'] ?? '') : '';
        if (preg_match('~^https?://~', $link)) {
            $this->go = [$m->kind === 'taxready' ? __('See the e-Invoice', [], $this->lang) : __('Correct the details', [], $this->lang), $link];
        }
        // Order dari kedai online ada halaman sendiri untuk disemak semula.
        if (! $this->go && $m->order?->from_shop && ($u = ShopDesk::link($m->order))) {
            $this->go = $m->kind === 'delivered' && ReviewDesk::open($m->order) ? [__('Review your items', [], $this->lang), "$u#reviews"] : [__('See your order', [], $this->lang), $u];
        }
        $this->locale($this->lang);
    }

    public function envelope(): Envelope
    {
        return new Envelope(from: new Address(config('mail.from.address'), $this->team->name), replyTo: $this->reply ? [new Address($this->reply, $this->team->name)] : [], subject: "$this->title, {$this->team->name}");
    }

    public function content(): Content
    {
        return new Content(view: 'mail.order', text: 'mail.order-text');
    }
}
