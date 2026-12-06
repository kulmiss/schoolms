<?php

declare(strict_types=1);

namespace Modules\Notifications\Channels;

use App\Models\School;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Modules\Notifications\Mail\NotificationMail;
use Modules\Notifications\Models\UserNotification;
use Throwable;

/** Email, through the server's mail settings (cPanel SMTP now; a provider later). */
final class MailDriver implements ChannelDriver
{
    public function send(School $school, User $user, UserNotification $notification): Delivery
    {
        if ($user->email === null || $user->email_verified_at === null) {
            return Delivery::skipped('No confirmed email address.');
        }

        try {
            Mail::to($user->email)->send(new NotificationMail($school, $notification));
        } catch (Throwable $e) {
            return Delivery::retry(mb_substr($e->getMessage(), 0, 200));
        }

        return Delivery::sent();
    }
}
