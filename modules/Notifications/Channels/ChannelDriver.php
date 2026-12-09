<?php

declare(strict_types=1);

namespace Modules\Notifications\Channels;

use App\Models\School;
use App\Models\User;
use Modules\Notifications\Models\UserNotification;

/** Sends one notification to one person by one channel. */
interface ChannelDriver
{
    public function send(School $school, User $user, UserNotification $notification): Delivery;
}
