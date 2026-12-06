<?php

declare(strict_types=1);

namespace Modules\Students\Imports;

use App\Imports\ImportColumn;
use App\Imports\ImportValues;
use App\Imports\RowCheck;
use Modules\Students\Models\Guardian;
use Modules\Students\Models\Student;
use Modules\Students\Models\StudentGuardian;

/**
 * Parent columns shared by the students and parents imports. A parent whose phone number is
 * already known is linked, never added twice (siblings share their parents).
 *
 * Needs $this->activity (ActivityLog).
 */
trait ImportsGuardians
{
    /** Words people use for each relation. */
    private const RELATION_WORDS = [
        'mother' => 'mother', 'mom' => 'mother', 'mum' => 'mother',
        'father' => 'father', 'dad' => 'father',
        'guardian' => 'guardian',
        'grandparent' => 'grandparent', 'grandmother' => 'grandparent', 'grandfather' => 'grandparent',
        'sibling' => 'sibling', 'brother' => 'sibling', 'sister' => 'sibling',
        'other' => 'other', 'aunt' => 'other', 'uncle' => 'other',
    ];

    /** @var array<string, Guardian|null> parents by phone, loaded once per import */
    private array $guardiansByPhone = [];

    /**
     * Loads, in one query, the parents with these phone numbers.
     *
     * @param  list<string>  $phones
     */
    private function loadGuardians(array $phones): void
    {
        $phones = array_values(array_unique(array_diff($phones, array_keys($this->guardiansByPhone))));

        foreach (array_chunk($phones, 500) as $chunk) {
            $found = Guardian::query()->whereIn('phone', $chunk)->get()->keyBy('phone');

            foreach ($chunk as $phone) {
                $this->guardiansByPhone[$phone] = $found->get($phone);
            }
        }
    }

    private function guardianByPhone(string $phone): ?Guardian
    {
        if (! array_key_exists($phone, $this->guardiansByPhone)) {
            $this->loadGuardians([$phone]);
        }

        return $this->guardiansByPhone[$phone] ?? null;
    }

    /**
     * Every parent phone written in the rows (to load them at once).
     *
     * @param  list<array<string, string|null>>  $rows
     * @return list<string>
     */
    private function phonesIn(array $rows): array
    {
        $phones = [];

        foreach ($rows as $row) {
            foreach (['guardian_phone', 'guardian2_phone'] as $key) {
                $phone = ImportValues::phone($row[$key] ?? null);

                if (is_string($phone)) {
                    $phones[] = $phone;
                }
            }
        }

        return $phones;
    }

    /**
     * @return list<ImportColumn>
     */
    private function guardianColumns(string $prefix, bool $contact): array
    {
        $n = $prefix === 'guardian' ? '1' : '2';
        $columns = [
            new ImportColumn($prefix.'_name', 'imports.columns.'.$prefix.'_name', false, $n === '1' ? 'Fatuma Ali' : '', 'imports.help.guardian_name'),
            new ImportColumn($prefix.'_relation', 'imports.columns.'.$prefix.'_relation', false, $n === '1' ? 'mother' : '', 'imports.help.relation'),
        ];

        if ($contact) {
            $columns[] = new ImportColumn($prefix.'_phone', 'imports.columns.'.$prefix.'_phone', false, $n === '1' ? '+251 911 111 111' : '', 'imports.help.phone');
            $columns[] = new ImportColumn($prefix.'_email', 'imports.columns.'.$prefix.'_email', false, '');
        }

        return $columns;
    }

    /**
     * Checks one parent's columns.
     *
     * @param  array<string, string|null>  $row
     * @return list<string> the parent's phone (empty when none)
     */
    private function checkGuardian(array $row, string $prefix, RowCheck $check, bool $required = false): array
    {
        $name = $row[$prefix.'_name'] ?? null;
        $others = array_filter([$row[$prefix.'_relation'] ?? null, $row[$prefix.'_phone'] ?? null, $row[$prefix.'_email'] ?? null]);

        if ($name === null) {
            if ($required || $others !== []) {
                $check->error($prefix.'_name', __('Write the parent\'s name.'));
            }

            return [];
        }

        [$first, $last] = ImportValues::splitName($name);

        if ($last === '') {
            $check->error($prefix.'_name', __('Write the first and last name.'));
        } elseif (mb_strlen($first) > 60 || mb_strlen($last) > 60) {
            $check->error($prefix.'_name', __('At most :max letters.', ['max' => '60']));
        }

        if (($row[$prefix.'_relation'] ?? null) !== null && $this->relation($row[$prefix.'_relation']) === null) {
            $check->error($prefix.'_relation', __('Write mother, father, guardian, grandparent, sibling or other.'));
        }

        $email = $row[$prefix.'_email'] ?? null;

        if ($email !== null && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $check->error($prefix.'_email', __('Not an email address.'));
        }

        $phone = ImportValues::phone($row[$prefix.'_phone'] ?? null);

        if ($phone === false) {
            $check->error($prefix.'_phone', __('Not a phone number.'));

            return [];
        }

        if ($phone === null) {
            return [];
        }

        $known = $this->guardianByPhone($phone);

        if ($known !== null) {
            $check->notes[] = __('Links to the parent already in the school: :name.', ['name' => $known->fullName()]);
        }

        return [$phone];
    }

    private function relation(?string $value): ?string
    {
        $value = mb_strtolower(trim((string) $value));

        return $value === '' ? 'guardian' : (self::RELATION_WORDS[$value] ?? null);
    }

    /**
     * Links (or adds and links) one parent of a row to a student.
     *
     * @param  array<string, string|null>  $row
     */
    private function attachGuardian(Student $student, array $row, string $prefix, bool $primary): void
    {
        $name = $row[$prefix.'_name'] ?? null;

        if ($name === null) {
            return;
        }

        $phone = ImportValues::phone($row[$prefix.'_phone'] ?? null) ?: null;
        $guardian = $phone === null ? null : $this->guardianByPhone($phone);

        if ($guardian === null) {
            [$first, $last] = ImportValues::splitName($name);
            // Logged once below as "parent linked" (with the name); no second log row for the same parent.
            $guardian = $this->activity->quietly(fn (): Guardian => Guardian::query()->create([
                'first_name' => $first,
                'last_name' => $last,
                'phone' => $phone,
                'email' => $row[$prefix.'_email'] ?? null,
            ]));

            if ($phone !== null) {
                // A later row with the same phone links this parent.
                $this->guardiansByPhone[$phone] = $guardian;
            }
        }

        if (StudentGuardian::query()->where('student_id', $student->id)->where('guardian_id', $guardian->id)->exists()) {
            return;
        }

        $hasPrimary = StudentGuardian::query()->where('student_id', $student->id)->where('is_primary', true)->exists();
        $link = [
            'relation' => $this->relation($row[$prefix.'_relation'] ?? null) ?? 'guardian',
            'is_primary' => $primary && ! $hasPrimary,
            'is_emergency' => $primary,
            'can_pick_up' => true,
        ];
        StudentGuardian::query()->create(['student_id' => $student->id, 'guardian_id' => $guardian->id] + $link);

        $this->activity->record('student.guardian_linked', ['type' => 'student', 'id' => $student->ulid, 'label' => $student->activityLabel()], [
            'guardian' => ['new' => $guardian->fullName()],
            'relation' => ['new' => $link['relation']],
        ]);
    }
}
