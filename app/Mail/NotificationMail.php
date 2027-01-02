<?php

namespace App\Mail;

use App\Support\Notifications;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Str;

/** The e-mail of a notification, in the language of who receives it (call locale() first). */
class NotificationMail extends Mailable
{
    public function __construct(private readonly string $name, private readonly string $type, private readonly array $params) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('mail.notif_subject', [
            'app' => config('splearn.name'),
            'text' => Str::limit(Notifications::text($this->type, $this->params), 90, '…'),
        ]));
    }

    public function content(): Content
    {
        return new Content(text: 'mail.plain', with: ['body' => __('mail.notif_body', [
            'name' => $this->name,
            'text' => Notifications::text($this->type, $this->params),
            'link' => mail_route(...Notifications::target($this->type, $this->params)),
            'app' => config('splearn.name'),
            'profile' => mail_route('profile.show'),
        ])]);
    }
}
