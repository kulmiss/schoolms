<?php

declare(strict_types=1);

namespace Modules\Notifications\Mail;

use App\Models\School;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Modules\Notifications\Models\UserNotification;

/** A notification as a short, plain email from the school. */
final class NotificationMail extends Mailable
{
    public function __construct(
        public readonly School $school,
        public readonly UserNotification $notification,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->notification->title.' · '.$this->school->name);
    }

    public function content(): Content
    {
        return new Content(view: 'notifications::mail', text: 'notifications::mail-text', with: [
            'school' => $this->school->name,
            'title' => $this->notification->title,
            'body' => $this->notification->body,
            'link' => rtrim((string) config('app.url'), '/').($this->notification->url ?? '/notifications'),
        ]);
    }
}
