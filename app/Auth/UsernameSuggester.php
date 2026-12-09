<?php

declare(strict_types=1);

namespace App\Auth;

use App\Models\User;
use Illuminate\Support\Str;

/**
 * Usernames are unique worldwide (D2). When one is taken, offer free ones.
 */
final class UsernameSuggester
{
    public function isAvailable(string $username): bool
    {
        return ! User::query()->where('username', $username)->exists();
    }

    /**
     * @return list<string>
     */
    public function suggest(string $wanted, ?string $schoolCode = null, int $limit = 3): array
    {
        $base = Str::of(LoginIdentifier::normalizeUsername($wanted))
            ->ascii()
            ->replaceMatches('/[^a-z0-9._-]+/', '')
            ->trim('._-')
            ->limit(24, '')
            ->toString();

        if (! LoginIdentifier::isValidUsername($base)) {
            $base = 'user'.$base;
        }

        $candidates = [];

        if ($schoolCode !== null && $schoolCode !== '') {
            $candidates[] = $base.'.'.Str::lower(Str::limit(preg_replace('/[^A-Za-z0-9]/', '', $schoolCode) ?? '', 6, ''));
        }

        foreach ([2, 3, 12, 21, 7, 99] as $number) {
            $candidates[] = $base.$number;
        }

        for ($i = 0; $i < 6; $i++) {
            $candidates[] = $base.random_int(100, 9999);
        }

        $candidates = array_values(array_unique(array_filter(
            $candidates,
            fn (string $c): bool => $c !== $wanted && LoginIdentifier::isValidUsername($c),
        )));

        $taken = User::query()->whereIn('username', $candidates)->pluck('username')->all();

        return array_slice(array_values(array_diff($candidates, $taken)), 0, $limit);
    }
}
