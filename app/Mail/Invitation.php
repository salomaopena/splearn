<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** For an account created by somebody else: the link to choose the password. */
class Invitation extends Mailable
{
    public function __construct(private readonly User $user, private readonly string $token, private readonly string $by) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('mail.welcome_subject', ['app' => config('splearn.name')]));
    }

    public function content(): Content
    {
        return new Content(text: 'mail.plain', with: ['body' => __('mail.welcome_body', [
            'name' => $this->user->name,
            'by' => $this->by,
            'app' => config('splearn.name'),
            'email' => $this->user->email,
            'days' => intdiv(config('auth.passwords.invitations.expire'), 24 * 60),
            'link' => $this->link(),
        ])]);
    }

    public function link(): string
    {
        return mail_route('password.reset', ['token' => $this->token, 'email' => $this->user->email]);
    }
}
