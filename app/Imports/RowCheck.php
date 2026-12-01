<?php

declare(strict_types=1);

namespace App\Imports;

/** The result of checking one row: errors stop it; a duplicate is skipped unless the person says yes. */
final class RowCheck
{
    /** @var array<string, string> column key => message */
    public array $errors = [];

    /** Why the row looks like something that already exists (null = not a duplicate). */
    public ?string $duplicate = null;

    /** @var list<string> things the person should know (for example "links to an existing parent") */
    public array $notes = [];

    public function error(string $column, string $message): self
    {
        $this->errors[$column] ??= $message;

        return $this;
    }

    public function ok(): bool
    {
        return $this->errors === [];
    }
}
