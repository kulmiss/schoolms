<?php

declare(strict_types=1);

namespace App\Platform;

use App\Models\School;
use App\Models\StoredFile;
use App\Models\User;
use App\Tenancy\CurrentSchool;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use LogicException;

/**
 * Deletes ALL data of a closed school for good (D170): every row tagged with the school, its
 * files, and the accounts of people who belonged to no other school. Kept: the school row
 * itself (name, code, status, dates: "this school existed and was closed") and our invoices
 * to it (accounting). Never runs for a school that is not closed.
 */
final class SchoolDataPurge
{
    /** Platform records about the school that must stay (accounting). */
    private const KEEP = ['platform_invoices'];

    public function __construct(
        private readonly CurrentSchool $context,
        private readonly PlatformAudit $audit,
    ) {}

    /**
     * @return array{rows: int, files: int, accounts_deleted: int, accounts_cleared: int}
     */
    public function run(School $school): array
    {
        if ($school->status !== School::STATUS_CLOSED) {
            throw new LogicException('Only the data of a closed school can be deleted.');
        }

        if ($school->data_deleted_at !== null) {
            return ['rows' => 0, 'files' => 0, 'accounts_deleted' => 0, 'accounts_cleared' => 0];
        }

        $tables = $this->tenantTables();
        $people = array_values(array_map(intval(...), DB::table('memberships')->where('school_id', $school->id)->distinct()->pluck('user_id')->all()));
        $files = $this->context->bypass(fn (): array => StoredFile::query()->where('school_id', $school->id)->get(['disk', 'path'])
            ->map(fn (StoredFile $f): array => [(string) $f->disk, (string) $f->path])->all());

        $done = DB::transaction(function () use ($school, $tables, $people): array {
            // The school row points at its logo file: let go of it first. Straight in the table:
            // the school's own activity log is about to go, so nothing is written there.
            DB::table('schools')->where('id', $school->id)->update(['logo_file_id' => null]);
            $rows = 0;

            foreach ($tables as $table) {
                $rows += DB::table($table)->where('school_id', $school->id)->delete();
            }

            [$deleted, $cleared] = $this->accounts($people);
            DB::table('schools')->where('id', $school->id)->update(['data_deleted_at' => now(), 'delete_data_on' => null, 'updated_at' => now()]);

            return ['rows' => $rows, 'accounts_deleted' => $deleted, 'accounts_cleared' => $cleared];
        });

        // Files go after the rows are gone for sure (a failed delete above keeps them).
        $deletedFiles = 0;

        foreach ($files as [$disk, $path]) {
            if ($path !== '' && Storage::disk($disk)->delete($path)) {
                $deletedFiles++;
            }
        }

        $school->refresh();
        $this->audit->record('school.data_deleted', $school, ['type' => 'school', 'id' => $school->ulid, 'label' => $school->name], [
            'rows' => ['new' => $done['rows']],
            'files' => ['new' => $deletedFiles],
            'accounts_deleted' => ['new' => $done['accounts_deleted']],
            'accounts_cleared' => ['new' => $done['accounts_cleared']],
        ]);

        return ['files' => $deletedFiles] + $done;
    }

    /**
     * Tables with a school_id column, children before parents (so no foreign key stops a delete).
     *
     * @return list<string>
     */
    public function tenantTables(): array
    {
        $tables = [];

        foreach (Schema::getTableListing(schemaQualified: false) as $table) {
            if (! in_array($table, self::KEEP, true) && Schema::hasColumn($table, 'school_id')) {
                $tables[] = $table;
            }
        }

        // parent => children that point at it
        $children = array_fill_keys($tables, []);

        foreach ($tables as $table) {
            foreach (Schema::getForeignKeys($table) as $key) {
                $parent = $key['foreign_table'];

                if ($parent !== $table && isset($children[$parent])) {
                    $children[$parent][] = $table;
                }
            }
        }

        $ordered = [];
        $state = [];
        $visit = function (string $table) use (&$visit, &$ordered, &$state, $children): void {
            if (($state[$table] ?? null) === 'done') {
                return;
            }

            if (($state[$table] ?? null) === 'busy') {
                throw new LogicException("Tables point at each other in a circle (at [$table]).");
            }

            $state[$table] = 'busy';

            foreach ($children[$table] as $child) {
                $visit($child);
            }

            $state[$table] = 'done';
            $ordered[] = $table;
        };

        sort($tables);

        foreach ($tables as $table) {
            $visit($table);
        }

        return $ordered;
    }

    /**
     * People of this school who belong to no other school and are not SchoolMS staff: their
     * account is deleted, or emptied of personal details when other records still point at it.
     *
     * @param  list<int>  $people
     * @return array{0: int, 1: int} deleted, cleared
     */
    private function accounts(array $people): array
    {
        $deleted = 0;
        $cleared = 0;
        $pointers = $this->userPointers();
        // A module's table: there only when the module is installed.
        $hasPush = Schema::hasTable('push_subscriptions');

        foreach (array_chunk($people, 500) as $chunk) {
            /** @var list<int> $alone */
            $alone = array_map(intval(...), User::query()->whereIn('id', $chunk)->whereNull('platform_role')
                ->whereNotExists(fn ($q) => $q->from('memberships')->whereColumn('memberships.user_id', 'users.id'))
                ->pluck('id')->all());

            if ($alone === []) {
                continue;
            }

            // What goes with the account: sign-ins, devices, reset links.
            $emails = DB::table('users')->whereIn('id', $alone)->whereNotNull('email')->pluck('email')->all();
            DB::table('sessions')->whereIn('user_id', $alone)->delete();
            DB::table('personal_access_tokens')->where('tokenable_type', User::class)->whereIn('tokenable_id', $alone)->delete();
            DB::table('login_events')->whereIn('user_id', $alone)->delete();
            DB::table('password_reset_tokens')->whereIn('email', $emails)->delete();

            if ($hasPush) {
                DB::table('push_subscriptions')->whereIn('user_id', $alone)->delete();
            }

            // Still pointed at from elsewhere (e.g. another school's records): emptied, not deleted.
            $used = [];

            foreach ($pointers as [$table, $column]) {
                foreach (DB::table($table)->whereIn($column, $alone)->distinct()->pluck($column) as $id) {
                    $used[(int) $id] = true;
                }
            }

            $free = array_values(array_filter($alone, fn (int $id): bool => ! isset($used[$id])));
            $kept = array_keys($used);
            $deleted += DB::table('users')->whereIn('id', $free)->delete();

            foreach ($kept as $id) {
                User::query()->whereKey($id)->firstOrFail()->forceFill([
                    'name' => 'Deleted user',
                    'email' => null,
                    'phone' => null,
                    'username' => null,
                    'google_id' => null,
                    'pin_hash' => null,
                    'two_factor_secret' => null,
                    'two_factor_recovery_codes' => null,
                    'password' => Str::password(40),
                ])->save();
                $cleared++;
            }
        }

        return [$deleted, $cleared];
    }

    /**
     * Columns anywhere that point at users, apart from the ones that go with the account.
     *
     * @return list<array{0: string, 1: string}>
     */
    private function userPointers(): array
    {
        $pointers = [];

        foreach (Schema::getTableListing(schemaQualified: false) as $table) {
            if (in_array($table, ['users', 'sessions', 'login_events', 'push_subscriptions'], true)) {
                continue;
            }

            foreach (Schema::getForeignKeys($table) as $key) {
                if ($key['foreign_table'] === 'users') {
                    $pointers[] = [$table, $key['columns'][0]];
                }
            }
        }

        return $pointers;
    }
}
