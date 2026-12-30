<?php

namespace App\Mail;

use App\Models\Platform;
use App\Models\SubBill;
use App\Models\Team;
use App\Models\User;
use App\Support\Sub;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Email langganan kepada admin kedai: peringatan dan resit. */
class SubMail extends Mailable
{
    public string $title;

    public string $text;

    public array $go;

    public string $lang;

    public Platform $p;

    public function __construct(public Team $team, public User $u, public string $kind, Sub $s, ?SubBill $b = null)
    {
        $this->lang = $u->preferredLocale();
        $this->p = Platform::mine();
        $was = app()->getLocale();
        app()->setLocale($this->lang);
        $app = config('app.name');
        $d = $s->end ? tarikh(Sub::last($s->end)) : '';
        [$this->title, $this->text] = match ($kind) {
            'paid' => [__('Payment received, thank you'), __(':shop is on the :plan plan until :d. Your receipt is :no for :rm.', ['shop' => $team->name, 'plan' => $b->plan_name, 'd' => tarikh(Sub::last($b->until_at)), 'no' => $b->receipt(), 'rm' => rm($b->amount)])],
            'grace' => [__('Your :app plan has ended', ['app' => $app]), __('Everything still works until :d. Pay before then so that orders from the marketplace and online shop keep coming in.', ['d' => tarikh(Sub::last($s->lock))])],
            'locked' => [__(':app is now read only', ['app' => $app]), __('You can still open and download everything for :shop, but new orders have stopped. Pay any time to carry on where you left off.', ['shop' => $team->name])],
            default => $s->state === 'trial'
                ? [trans_choice('Your free trial ends in :n day|Your free trial ends in :n days', $s->days(), ['n' => $s->days()]), __('The last day is :d. Choose a plan now and the days you have left are kept.', ['d' => $d])]
                : [trans_choice('Your plan ends in :n day|Your plan ends in :n days', $s->days(), ['n' => $s->days()]), __('The last day is :d. Nothing is charged by itself, so pay when you are ready. The new period starts after this one.', ['d' => $d])],
        };
        $this->go = $kind === 'paid' ? [__('See the receipt'), route('billing.receipt', $b->id)] : [__('Choose a plan'), route('billing')];
        app()->setLocale($was);
        $this->locale($this->lang);
    }

    public function envelope(): Envelope
    {
        return new Envelope(from: new Address(config('mail.from.address'), config('app.name')), replyTo: $this->p->email ? [new Address($this->p->email, $this->p->title())] : [], subject: $this->title);
    }

    public function content(): Content
    {
        return new Content(view: 'mail.sub', text: 'mail.sub-text');
    }
}
