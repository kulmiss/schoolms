<?php

declare(strict_types=1);

namespace Modules\Finance;

use App\Activity\ActivityLog;
use App\Files\PrivateFiles;
use App\Models\School;
use App\Models\User;
use App\Money\Money;
use App\Tenancy\CurrentSchool;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Finance\Models\FinanceCategory;
use Modules\Finance\Models\FinanceEntry;
use Throwable;

/**
 * The expense and other income log (D114–D117). Entries are never edited or deleted, only voided
 * with a reason. A bill photo or PDF is stored privately.
 */
final class Ledger
{
    /** How far back an entry may be dated. */
    public const BACKDATE_DAYS = 366;

    /** Categories a school starts with (it can rename, add and delete them). */
    public const DEFAULTS = [
        'expense' => ['Salaries', 'Rent', 'Electricity and water', 'Teaching supplies', 'Repairs', 'Transport', 'Food', 'Other expenses'],
        'income' => ['Donations', 'Uniform and book sales', 'Grants', 'Other income'],
    ];

    public function __construct(
        private readonly ActivityLog $activity,
        private readonly PrivateFiles $files,
        private readonly CurrentSchool $context,
    ) {}

    /** Makes the starting categories once, the first time a school opens the log. */
    public function ensureDefaults(): void
    {
        if (FinanceCategory::query()->withTrashed()->exists()) {
            return;
        }

        DB::transaction(function (): void {
            // Two first visits at once must not make two sets: wait on the school row, then look again.
            School::query()->whereKey($this->context->idOrFail())->lockForUpdate()->first();

            if (FinanceCategory::query()->withTrashed()->exists()) {
                return;
            }

            foreach (self::DEFAULTS as $kind => $names) {
                foreach ($names as $i => $name) {
                    FinanceCategory::query()->create(['kind' => $kind, 'name' => (string) __($name), 'sort' => $i + 1]);
                }
            }
        });
    }

    /**
     * @param  array{kind: string, category: FinanceCategory, amount: int, happened_on: string, method: string, reference: ?string,
     *     party: ?string, note: ?string}  $data
     */
    public function record(array $data, ?UploadedFile $bill, User $user, ?int $by): FinanceEntry
    {
        $school = $this->school();
        $today = Carbon::now($school->timezone)->toDateString();
        $errors = [];

        if (! in_array($data['kind'], FinanceCategory::KINDS, true) || $data['category']->kind !== $data['kind'] || $data['category']->trashed()) {
            $errors['category'] = __('Choose a category of this kind.');
        }

        if ($data['amount'] <= 0 || $data['amount'] > Money::MAX) {
            $errors['amount'] = __('Enter an amount above 0.');
        }

        if ($data['happened_on'] > $today || $data['happened_on'] < Carbon::parse($today)->subDays(self::BACKDATE_DAYS)->toDateString()) {
            $errors['happened_on'] = __('The date must be today or in the last :days days.', ['days' => self::BACKDATE_DAYS]);
        }

        if (! in_array($data['method'], FinanceEntry::METHODS, true)) {
            $errors['method'] = __('Choose how it was paid.');
        } elseif ($data['method'] !== 'cash' && ($data['reference'] === null || $data['reference'] === '')) {
            $errors['reference'] = __('Enter the bank or mobile money reference.');
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $stored = $bill === null ? null : $this->files->storeDocument($bill, 'finance.bills', $user, 'bill');

        try {
            return DB::transaction(function () use ($data, $stored, $by, $school): FinanceEntry {
                $entry = FinanceEntry::query()->create(['kind' => $data['kind'], 'category_id' => $data['category']->id, 'amount' => $data['amount'],
                    'happened_on' => $data['happened_on'], 'method' => $data['method'], 'reference' => $data['method'] === 'cash' ? null : $data['reference'],
                    'party' => $data['party'], 'note' => $data['note'], 'stored_file_id' => $stored?->id, 'created_by' => $by]);
                $this->activity->record("finance.{$data['kind']}_recorded", $this->subject($entry, $data['category']),
                    ['amount' => ['new' => Money::format($data['amount'], $school->currency)], 'category' => ['new' => $data['category']->name]]);

                return $entry;
            });
        } catch (Throwable $e) {
            // No entry: the stored bill must not stay behind.
            if ($stored !== null) {
                DB::transaction(fn () => $this->files->delete($stored));
            }

            throw $e;
        }
    }

    public function void(FinanceEntry $entry, string $reason, ?int $by): void
    {
        DB::transaction(function () use ($entry, $reason, $by): void {
            $fresh = FinanceEntry::query()->whereKey($entry->id)->lockForUpdate()->firstOrFail();

            if ($fresh->voided_at !== null) {
                throw ValidationException::withMessages(['reason' => __('This entry is already void.')]);
            }

            $fresh->update(['voided_at' => now(), 'voided_by' => $by, 'void_reason' => $reason]);
            $category = FinanceCategory::query()->withTrashed()->findOrFail($fresh->category_id);
            $this->activity->record("finance.{$fresh->kind}_voided", $this->subject($fresh, $category), ['reason' => ['new' => $reason]]);
        });
    }

    /**
     * @return array{type: string, id: string, label: string}
     */
    private function subject(FinanceEntry $entry, FinanceCategory $category): array
    {
        return ['type' => 'finance_entry', 'id' => $entry->ulid,
            'label' => $category->name.' · '.Money::format($entry->amount, $this->school()->currency).' · '.$entry->happened_on->toDateString()];
    }

    private function school(): School
    {
        return School::query()->findOrFail($this->context->idOrFail());
    }
}
