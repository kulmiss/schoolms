<?php

declare(strict_types=1);

namespace App\Imports;

use App\Models\User;

/**
 * Something a module lets schools import from Excel or CSV (D66).
 * The core reads the file, keeps the rows, shows the preview and runs the import;
 * the importer checks and saves rows.
 */
interface Importer
{
    /** For example "students". */
    public function key(): string;

    /** Text key of the name, for example "imports.types.students". */
    public function label(): string;

    /** The person needs this permission (and the module must be on). */
    public function permission(): string;

    /** The module that must be on. */
    public function module(): string;

    /**
     * Columns this person may fill (protected fields they may not change are left out).
     *
     * @return list<ImportColumn>
     */
    public function columns(User $user): array;

    /**
     * Checks every row against the database and the other rows of the file.
     *
     * @param  list<array<string, string|null>>  $rows  values by column key
     * @return list<RowCheck> one per row, same order
     */
    public function check(array $rows, User $user): array;

    /**
     * Checks that apply to the whole run, for example plan limits (null = fine).
     * At run time this is called inside the import's transaction with the school locked,
     * so save() need not check those limits again row by row.
     *
     * @param  list<array<string, string|null>>  $rows  only the rows that will be saved
     */
    public function checkRun(array $rows, User $user): ?string;

    /**
     * Saves one checked row. Runs inside the import's transaction (after checkRun()).
     *
     * @param  array<string, string|null>  $row
     * @return array{label: string, code?: string|null}
     */
    public function save(array $row, User $user): array;
}
