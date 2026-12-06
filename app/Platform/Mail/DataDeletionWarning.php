<?php

declare(strict_types=1);

namespace App\Platform\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** D170: 7 days before a closed school's data is deleted for good, the owner is told. */
final class DataDeletionWarning extends Mailable
{
    public function __construct(public readonly string $school, public readonly string $date) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: (string) __('The data of :school will be deleted on :date', ['school' => $this->school, 'date' => $this->date]));
    }

    public function content(): Content
    {
        return new Content(text: 'platform.data-deletion-text', with: ['school' => $this->school, 'date' => $this->date]);
    }
}
