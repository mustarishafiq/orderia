<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Amaran segera dan ringkasan pagi kepada staf kedai. */
class AlertMail extends Mailable
{
    public string $lang;

    /** @param list<array<string,mixed>> $rows */
    public function __construct(public User $u, public string $title, public ?array $facts, public array $rows)
    {
        $this->lang = $u->preferredLocale();
        $this->locale($this->lang);
    }

    public function envelope(): Envelope
    {
        return new Envelope(from: new Address(config('mail.from.address'), config('app.name')), subject: ($this->facts['title'] ?? $this->title).', '.$this->u->team->name);
    }

    public function content(): Content
    {
        return new Content(view: 'mail.alert', text: 'mail.alert-text');
    }
}
