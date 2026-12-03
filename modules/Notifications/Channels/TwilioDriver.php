<?php

declare(strict_types=1);

namespace Modules\Notifications\Channels;

use App\Models\School;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Modules\Notifications\Models\MessageProvider;
use Modules\Notifications\Models\UserNotification;
use Modules\Notifications\Phone;

/**
 * SMS and WhatsApp through Twilio (D118): the school's own account if it has one (no platform
 * credits), else the platform's. Text only: the title, then the body.
 */
final class TwilioDriver implements ChannelDriver
{
    public function __construct(
        private readonly bool $whatsapp,
    ) {}

    public function send(School $school, User $user, UserNotification $notification): Delivery
    {
        $to = Phone::e164($user->phone);

        if ($to === null) {
            return Delivery::skipped('No phone number in international form (+…).');
        }

        [$sid, $token, $from] = $this->account($school);

        if ($sid === '' || $token === '' || $from === '') {
            return Delivery::failed($this->whatsapp ? 'No WhatsApp number set up.' : 'No SMS number set up.');
        }

        $prefix = $this->whatsapp ? 'whatsapp:' : '';

        try {
            $response = Http::asForm()->withBasicAuth($sid, $token)->timeout(15)
                ->post("https://api.twilio.com/2010-04-01/Accounts/$sid/Messages.json", ['To' => $prefix.$to, 'From' => $prefix.$from,
                    'Body' => self::text($notification)]);
        } catch (ConnectionException) {
            return Delivery::retry('Twilio could not be reached.');
        }

        if ($response->successful()) {
            return Delivery::sent((string) $response->json('sid'));
        }

        // 4xx: wrong number or account problem (will not work by trying again); 5xx/429: try later.
        $note = 'Twilio '.$response->status().': '.mb_substr((string) $response->json('message'), 0, 180);

        return $response->status() >= 500 || $response->status() === 429 ? Delivery::retry($note) : Delivery::failed($note);
    }

    public static function text(UserNotification $notification): string
    {
        return $notification->title."\n".$notification->body;
    }

    /** True when the school pays its own provider (no platform credits). */
    public static function ownAccount(School $school, bool $whatsapp): bool
    {
        $own = MessageProvider::query()->withoutGlobalScopes()->where('school_id', $school->id)->first();

        return $own !== null && ($whatsapp ? $own->whatsapp_from : $own->sms_from) !== null;
    }

    /**
     * @return array{0: string, 1: string, 2: string} account, token, from
     */
    private function account(School $school): array
    {
        $own = MessageProvider::query()->withoutGlobalScopes()->where('school_id', $school->id)->first();
        $ownFrom = $own === null ? null : ($this->whatsapp ? $own->whatsapp_from : $own->sms_from);

        if ($own !== null && $ownFrom !== null) {
            return [$own->account_sid, $own->auth_token, $ownFrom];
        }

        return [(string) config('services.twilio.account_sid'), (string) config('services.twilio.auth_token'),
            (string) config($this->whatsapp ? 'services.twilio.whatsapp_from' : 'services.twilio.sms_from')];
    }
}
