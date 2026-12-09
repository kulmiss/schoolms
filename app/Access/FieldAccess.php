<?php

declare(strict_types=1);

namespace App\Access;

enum FieldAccess: string
{
    case Hidden = 'hidden';
    case View = 'view';
    case Edit = 'edit';

    public function rank(): int
    {
        return match ($this) {
            self::Hidden => 0,
            self::View => 1,
            self::Edit => 2,
        };
    }

    public function canView(): bool
    {
        return $this !== self::Hidden;
    }

    public function canEdit(): bool
    {
        return $this === self::Edit;
    }

    public static function strongest(self ...$levels): self
    {
        $best = self::Hidden;

        foreach ($levels as $level) {
            if ($level->rank() > $best->rank()) {
                $best = $level;
            }
        }

        return $best;
    }
}
