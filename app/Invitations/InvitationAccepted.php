<?php

declare(strict_types=1);

namespace App\Invitations;

use App\Models\Invitation;
use App\Models\Membership;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Fired inside the school's context. Roles (step 5) listen to give the invited role.
 */
final class InvitationAccepted
{
    use Dispatchable;

    public function __construct(
        public readonly Invitation $invitation,
        public readonly Membership $membership,
    ) {}
}
