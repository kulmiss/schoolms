<?php

declare(strict_types=1);

namespace Modules\Notifications;

/** Phone numbers for SMS and WhatsApp: international form only ("+254712345678"). */
final class Phone
{
    public static function e164(?string $phone): ?string
    {
        if ($phone === null) {
            return null;
        }

        $digits = preg_replace('/[\s\-().]/', '', $phone) ?? '';

        if (str_starts_with($digits, '00')) {
            $digits = '+'.substr($digits, 2);
        }

        return preg_match('/^\+[1-9]\d{7,14}$/', $digits) === 1 ? $digits : null;
    }
}
