<?php

declare(strict_types=1);

namespace Modules\Exams;

use App\Activity\ActivityLog;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;
use Modules\Academic\Models\SchoolClass;
use Modules\Exams\Models\GradeBand;
use Modules\Exams\Models\GradingScale;
use Modules\Exams\Models\GradingScaleClass;

/**
 * Grading scales (D82). Two are built in and made the first time they are needed:
 * "Standard (A–E)" by percent, and "Words (KG)". KG classes use the words scale and every
 * other class the standard one, until the school chooses another scale for the class.
 */
final class Grading
{
    /** key => [name, kind, bands: list of [label, remark, min percent, points, is pass]] */
    public const BUILT_IN = [
        'standard' => ['Standard (A–E)', 'marks', [
            ['A', 'Excellent', '80.00', '4.00', true],
            ['B', 'Very good', '70.00', '3.00', true],
            ['C', 'Good', '60.00', '2.00', true],
            ['D', 'Fair', '50.00', '1.00', true],
            ['E', 'Needs to improve', '0.00', '0.00', false],
        ]],
        'words' => ['Words (KG)', 'words', [
            ['Excellent', null, null, null, true],
            ['Very good', null, null, null, true],
            ['Good', null, null, null, true],
            ['Developing', null, null, null, true],
            ['Needs support', null, null, null, false],
        ]],
    ];

    public const MAX_BANDS = 20;

    public function __construct(private readonly ActivityLog $activity) {}

    /**
     * Every scale with its bands, built-in ones first.
     *
     * @return Collection<int, GradingScale>
     */
    public function scales(): Collection
    {
        $this->ensureBuiltIn();

        return GradingScale::query()->with('bands')->orderBy('name')->orderBy('id')->get()
            ->sortBy(fn (GradingScale $s): int => $s->isBuiltIn() ? 0 : 1)->values();
    }

    public function builtIn(string $key): GradingScale
    {
        $this->ensureBuiltIn();

        return GradingScale::query()->with('bands')->where('key', $key)->sole();
    }

    /**
     * The scale of each class: the school's choice, or the default for its level.
     *
     * @param  Collection<int, SchoolClass>  $classes
     * @return array<int, GradingScale> class id => scale
     */
    public function scalesFor(Collection $classes): array
    {
        $scales = $this->scales()->keyBy('id');
        $chosen = GradingScaleClass::query()->whereIn('class_id', $classes->pluck('id'))->pluck('grading_scale_id', 'class_id');
        $standard = $scales->firstWhere('key', 'standard');
        $words = $scales->firstWhere('key', 'words');
        $result = [];

        foreach ($classes as $class) {
            $id = $chosen->get($class->id);
            $result[$class->id] = ($id !== null ? $scales->get($id) : null)
                ?? ($class->level === 'kg' ? $words : $standard)
                ?? throw new LogicException('The built-in grading scales are missing.');
        }

        return $result;
    }

    public function scaleFor(SchoolClass $class): GradingScale
    {
        return $this->scalesFor(collect([$class]))[$class->id];
    }

    /**
     * The band for a percent on a marks scale: the one with the highest start at or below it.
     */
    public static function bandFor(GradingScale $scale, float $percent): ?GradeBand
    {
        return $scale->bands->filter(fn (GradeBand $b): bool => $b->min_percent !== null && (float) $b->min_percent <= $percent + 1e-9)
            ->sortByDesc(fn (GradeBand $b): float => (float) $b->min_percent)->first();
    }

    /**
     * Checks a list of bands for a scale kind and saves them in place of the old ones.
     *
     * @param  array<int, array{label: string, remark?: string|null, min_percent?: float|int|string|null, points?: float|int|string|null, is_pass?: bool}>  $bands
     */
    public function saveBands(GradingScale $scale, array $bands): void
    {
        $this->checkBands($scale->kind, $bands);

        DB::transaction(function () use ($scale, $bands): void {
            $scale->bands()->delete();

            foreach (array_values($bands) as $i => $band) {
                GradeBand::query()->create([
                    'grading_scale_id' => $scale->id,
                    'label' => trim($band['label']),
                    'remark' => isset($band['remark']) && trim((string) $band['remark']) !== '' ? trim((string) $band['remark']) : null,
                    'min_percent' => $scale->kind === 'marks' ? number_format((float) ($band['min_percent'] ?? 0), 2, '.', '') : null,
                    'points' => isset($band['points']) && $band['points'] !== '' ? number_format((float) $band['points'], 2, '.', '') : null,
                    'is_pass' => (bool) ($band['is_pass'] ?? true),
                    'sort' => ($i + 1) * 10,
                ]);
            }
        });
    }

    /**
     * @param  array<int, array{label: string, remark?: string|null, min_percent?: float|int|string|null, points?: float|int|string|null, is_pass?: bool}>  $bands
     */
    public function checkBands(string $kind, array $bands): void
    {
        if (count($bands) < 2 || count($bands) > self::MAX_BANDS) {
            throw ValidationException::withMessages(['bands' => __('A scale needs 2 to :max grades.', ['max' => self::MAX_BANDS])]);
        }

        $labels = array_map(fn (array $b): string => mb_strtolower(trim($b['label'])), $bands);

        if (count(array_unique($labels)) !== count($labels)) {
            throw ValidationException::withMessages(['bands' => __('Each grade needs its own name.')]);
        }

        if (! in_array(true, array_map(fn (array $b): bool => (bool) ($b['is_pass'] ?? true), $bands), true)) {
            throw ValidationException::withMessages(['bands' => __('At least one grade must be a pass.')]);
        }

        if ($kind === 'words') {
            return;
        }

        $mins = [];

        foreach ($bands as $band) {
            $min = $band['min_percent'] ?? null;

            if (! is_numeric($min) || (float) $min < 0 || (float) $min > 100) {
                throw ValidationException::withMessages(['bands' => __('Each grade needs a lowest % from 0 to 100.')]);
            }

            $mins[] = number_format((float) $min, 2, '.', '');
        }

        if (count(array_unique($mins)) !== count($mins)) {
            throw ValidationException::withMessages(['bands' => __('Two grades start at the same %.')]);
        }

        if (! in_array('0.00', $mins, true)) {
            throw ValidationException::withMessages(['bands' => __('One grade must start at 0%, so every mark gets a grade.')]);
        }
    }

    private function ensureBuiltIn(): void
    {
        if (GradingScale::query()->whereNotNull('key')->count() === count(self::BUILT_IN)) {
            return;
        }

        $this->activity->quietly(function (): void {
            foreach (self::BUILT_IN as $key => [$name, $kind, $bands]) {
                $scale = GradingScale::query()->createOrFirst(['key' => $key], ['name' => $name, 'kind' => $kind]);

                if ($scale->wasRecentlyCreated) {
                    $this->saveBands($scale, array_map(fn (array $b): array => [
                        'label' => $b[0], 'remark' => $b[1], 'min_percent' => $b[2], 'points' => $b[3], 'is_pass' => $b[4],
                    ], $bands));
                }
            }
        });
    }
}
