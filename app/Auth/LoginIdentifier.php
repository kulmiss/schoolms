<?php

declare(strict_types=1);

namespace App\Auth;

use App\Models\User;

/**
 * One login box for everyone: email, phone (+country code) or username.
 */
final class LoginIdentifier
{
    public const USERNAME_PATTERN = '/^[a-z][a-z0-9._-]{2,31}$/';

    public static function normalizeUsername(string $username): string
    {
        return mb_strtolower(trim($username));
    }

    public static function isValidUsername(string $username): bool
    {
        return preg_match(self::USERNAME_PATTERN, $username) === 1
            && ! str_contains($username, '..')
            && ! in_array(substr($username, -1), ['.', '_', '-'], true);
    }

    /**
     * Phones are stored in international form: + and 8-15 digits.
     */
    public static function normalizePhone(string $phone): ?string
    {
        $phone = trim($phone);

        if (! str_starts_with($phone, '+')) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        return preg_match('/^[1-9]\d{7,14}$/', $digits) === 1 ? '+'.$digits : null;
    }

    public function find(string $login): ?User
    {
        $login = trim($login);

        if ($login === '') {
            return null;
        }

        if (str_contains($login, '@')) {
            return User::query()->where('email', mb_strtolower($login))->first();
        }

        $phone = self::normalizePhone($login);

        if ($phone !== null) {
            return User::query()->where('phone', $phone)->first();
        }

        return User::query()->where('username', self::normalizeUsername($login))->first();
    }
}
