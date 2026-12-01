<?php

declare(strict_types=1);

namespace App\Invitations;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class InvitationNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $schoolName,
        public readonly string $personName,
        public readonly string $token,
        public readonly string $code,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__(':school invited you to SchoolMS', ['school' => $this->schoolName]))
            ->greeting(__('Hello :name,', ['name' => $this->personName]))
            ->line(__(':school invited you to join them on SchoolMS.', ['school' => $this->schoolName]))
            ->action(__('Accept invitation'), url('/invite/'.$this->token))
            ->line(__('Or open SchoolMS and enter this code: :code', ['code' => $this->code]))
            ->line(__('This invitation is valid for 7 days.'));
    }
}
