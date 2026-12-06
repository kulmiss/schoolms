<?php

declare(strict_types=1);

namespace App\Portal;

use App\Models\User;

/**
 * A card on the parent portal, given by a module (attendance today, fees owed, latest results…).
 * Modules plug in through PortalCards; the portal shows whatever cards are on. A card is plain
 * data the screen draws the same way for every module: text keys the screen translates, and
 * values already written the school's way (money, dates).
 */
interface PortalCard
{
    /** Order on the page (lower first). */
    public function order(): int;

    /** True: one card per child (the child is given). False: one card for the whole page. audience: "parent" or "student". */
    public function perChild(): bool;

    /**
     * title, label, value_key and note are text keys the screen translates; value is ready text.
     * tone: "good", "bad" or "muted". null = nothing to show.
     *
     * @return array{title: string, lines: list<array{label: string, value?: string, value_key?: string, tone?: string}>, link?: string|null, note?: string|null}|null
     */
    public function card(User $viewer, ?int $studentId, string $audience): ?array;
}
