<?php

declare(strict_types=1);

namespace Modules\Notifications;

use App\Models\School;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\Notifications\Models\MessageCredit;
use Modules\Notifications\Models\NotificationDelivery;

/**
 * SMS/WhatsApp credits bought from the platform (D119): a book per school. The Super Admin adds
 * credits; each message takes its cost before it goes; a message that fails gets them back.
 */
final class Credits
{
    public function balance(int $schoolId): int
    {
        return (int) MessageCredit::query()->withoutGlobalScopes()->where('school_id', $schoolId)->sum('change');
    }

    public function add(School $school, int $amount, string $note, ?int $by): void
    {
        if ($amount === 0 || abs($amount) > 1_000_000) {
            throw new InvalidArgumentException('Add between 1 and 1,000,000 credits (below 0 to take some away).');
        }

        DB::transaction(function () use ($school, $amount, $note, $by): void {
            $this->lock($school->id);

            if ($amount < 0 && $this->balance($school->id) + $amount < 0) {
                throw new InvalidArgumentException('A school cannot have fewer than 0 credits.');
            }

            MessageCredit::query()->withoutGlobalScopes()->create(['school_id' => $school->id, 'kind' => 'added', 'change' => $amount,
                'note' => $note, 'added_by' => $by]);
        });
    }

    /** Takes the cost of one message, if the school has enough. Call inside a transaction. */
    public function spend(NotificationDelivery $delivery, int $cost): bool
    {
        $this->lock($delivery->school_id);

        if ($this->balance($delivery->school_id) < $cost) {
            return false;
        }

        MessageCredit::query()->withoutGlobalScopes()->create(['school_id' => $delivery->school_id, 'kind' => 'used', 'change' => -$cost,
            'notification_delivery_id' => $delivery->id]);

        return true;
    }

    /** A message that could not be sent: its credits come back. */
    public function giveBack(NotificationDelivery $delivery): void
    {
        if ($delivery->credits <= 0) {
            return;
        }

        MessageCredit::query()->withoutGlobalScopes()->create(['school_id' => $delivery->school_id, 'kind' => 'returned', 'change' => $delivery->credits,
            'notification_delivery_id' => $delivery->id, 'note' => 'Not sent']);
    }

    /** One message at a time per school, so two cannot spend the same last credit. */
    private function lock(int $schoolId): void
    {
        School::query()->whereKey($schoolId)->lockForUpdate()->first();
    }

    /**
     * Credits one SMS costs: one per part. Plain GSM text fits 160 characters (153 per part when
     * longer; ^ { } [ ] ~ \ | € count twice); any other letter (e.g. Amharic, Arabic, emoji) makes
     * it 70 (67 per part).
     */
    public static function smsParts(string $text): int
    {
        $basic = "@£\$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !\"#¤%&'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà";
        $extended = '^{}\\[~]|€';
        $units = 0;
        $gsm = true;

        foreach (mb_str_split($text) as $char) {
            if (str_contains($extended, $char)) {
                $units += 2;
            } elseif (str_contains($basic, $char)) {
                $units++;
            } else {
                $gsm = false;
                break;
            }
        }

        if (! $gsm) {
            // UCS-2: counted in UTF-16 units (an emoji takes two).
            $units = intdiv(strlen((string) mb_convert_encoding($text, 'UTF-16BE', 'UTF-8')), 2);
        }

        [$single, $part] = $gsm ? [160, 153] : [70, 67];

        return $units <= $single ? 1 : intdiv($units + $part - 1, $part);
    }
}
