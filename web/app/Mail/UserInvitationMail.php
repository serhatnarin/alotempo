<?php

declare(strict_types=1);

namespace App\Mail;

use Carbon\CarbonImmutable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** The invitation e-mail, in the invitee's language (ADR-0039). */
final class UserInvitationMail extends Mailable
{
    public function __construct(
        public readonly string $tenantName,
        public readonly string $inviteeName,
        public readonly string $url,
        public readonly CarbonImmutable $expiresAt,
        string $mailLocale,
    ) {
        $this->locale($mailLocale);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('You are invited to :tenant on alotempo', ['tenant' => $this->tenantName]));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.invitation');
    }
}
