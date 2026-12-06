<?php

declare(strict_types=1);

namespace App\Billing\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** A short plain email to SchoolMS staff (e.g. an upgrade request). */
final class PlatformAlertMail extends Mailable
{
    public function __construct(public readonly string $subjectLine, public readonly string $text) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine);
    }

    public function content(): Content
    {
        return new Content(text: 'billing.alert-text', with: ['text' => $this->text]);
    }
}
