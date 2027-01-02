<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** E-mail with the link to choose a new password. */
class PasswordLink extends Mailable
{
    public function __construct(private readonly User $user, private readonly string $token) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('mail.reset_subject', ['app' => config('splearn.name')]));
    }

    public function content(): Content
    {
        return new Content(text: 'mail.plain', with: ['body' => __('mail.reset_body', [
            'name' => $this->user->name,
            'link' => $this->link(),
            'minutes' => config('auth.passwords.users.expire'),
        ])]);
    }

    /** With SP_PUBLIC_URL, the address never comes from the request: the Host header can be forged. */
    public function link(): string
    {
        $path = route('password.reset', ['token' => $this->token, 'email' => $this->user->email], false);
        $public = config('splearn.public_url');

        return $public ? $public.$path : url($path);
    }
}
