<?php

declare(strict_types=1);

namespace Modules\Academic\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Academic\Models\AcademicYear;
use Modules\Academic\Models\Term;
use Modules\Academic\Overlaps;

/**
 * School years and their terms. One year is "current". An archived year is read-only.
 */
final class YearController extends Controller
{
    /** A school year is between 4 weeks and 18 months long. */
    private const MIN_DAYS = 28;

    private const MAX_DAYS = 550;

    public function index(): JsonResponse
    {
        $years = AcademicYear::query()->with('terms')->orderByDesc('starts_on')->get();

        return response()->json(['data' => $years->map($this->present(...))->values()]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);

        $year = DB::transaction(function () use ($data): AcademicYear {
            // The first year of a school becomes its current year.
            $isFirst = ! AcademicYear::query()->exists();

            return AcademicYear::query()->create($data + ['is_current' => $isFirst]);
        });

        return response()->json($this->present($year->load('terms')), 201);
    }

    public function update(Request $request, AcademicYear $year): JsonResponse
    {
        $this->assertWritable($year);
        $data = $this->validated($request, $year);

        $outside = $year->terms->first(fn (Term $t): bool => $t->starts_on->toDateString() < $data['starts_on'] || $t->ends_on->toDateString() > $data['ends_on']);

        if ($outside !== null) {
            throw ValidationException::withMessages(['starts_on' => __('Term ":term" would be outside the year. Change the term first.', ['term' => $outside->name])]);
        }

        $year->update($data);

        return response()->json($this->present($year->refresh()->load('terms')));
    }

    public function setCurrent(AcademicYear $year): JsonResponse
    {
        if ($year->isArchived()) {
            abort(409, __('An archived year cannot be the current year.'));
        }

        DB::transaction(function () use ($year): void {
            AcademicYear::query()->where('is_current', true)->whereKeyNot($year->id)->get()
                ->each(fn (AcademicYear $other) => $other->update(['is_current' => false]));
            $year->update(['is_current' => true]);
        });

        return response()->json($this->present($year->refresh()->load('terms')));
    }

    public function archive(AcademicYear $year): JsonResponse
    {
        if ($year->is_current) {
            abort(409, __('The current year cannot be archived. Make another year current first.'));
        }

        $year->update(['archived_at' => $year->archived_at ?? now()]);

        return response()->json($this->present($year->refresh()->load('terms')));
    }

    public function unarchive(AcademicYear $year): JsonResponse
    {
        $year->update(['archived_at' => null]);

        return response()->json($this->present($year->refresh()->load('terms')));
    }

    public function destroy(AcademicYear $year): JsonResponse
    {
        if ($year->is_current) {
            abort(409, __('The current year cannot be deleted.'));
        }

        $this->assertWritable($year);
        $year->delete();

        return response()->json(['ok' => true]);
    }

    public function storeTerm(Request $request, AcademicYear $year): JsonResponse
    {
        $this->assertWritable($year);
        $term = $year->terms()->create($this->validatedTerm($request, $year));

        return response()->json($this->presentTerm($term), 201);
    }

    public function updateTerm(Request $request, Term $term): JsonResponse
    {
        $year = $this->yearOf($term);
        $this->assertWritable($year);
        $term->update($this->validatedTerm($request, $year, $term));

        return response()->json($this->presentTerm($term->refresh()));
    }

    public function destroyTerm(Term $term): JsonResponse
    {
        $this->assertWritable($this->yearOf($term));
        $term->delete();

        return response()->json(['ok' => true]);
    }

    /** Terms of a year in the recycle bin are out of reach too. */
    private function yearOf(Term $term): AcademicYear
    {
        $year = $term->year;

        if ($year === null || $year->trashed()) {
            abort(404);
        }

        return $year;
    }

    private function assertWritable(AcademicYear $year): void
    {
        if ($year->isArchived()) {
            abort(409, __('This year is archived (read-only). Unarchive it to change it.'));
        }
    }

    /**
     * @return array{name: string, starts_on: string, ends_on: string}
     */
    private function validated(Request $request, ?AcademicYear $year = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:40'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after:starts_on'],
        ]);

        $days = Carbon::parse($data['starts_on'])->diffInDays(Carbon::parse($data['ends_on'])) + 1;

        if ($days < self::MIN_DAYS || $days > self::MAX_DAYS) {
            throw ValidationException::withMessages(['ends_on' => __('A school year is between 4 weeks and 18 months long.')]);
        }

        if (Overlaps::year($data['starts_on'], $data['ends_on'], $year?->id)) {
            throw ValidationException::withMessages(['starts_on' => __('Another year already covers these dates.')]);
        }

        return ['name' => trim($data['name']), 'starts_on' => $data['starts_on'], 'ends_on' => $data['ends_on']];
    }

    /**
     * @return array{name: string, starts_on: string, ends_on: string}
     */
    private function validatedTerm(Request $request, AcademicYear $year, ?Term $term = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:40'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
        ]);

        if ($data['starts_on'] < $year->starts_on->toDateString() || $data['ends_on'] > $year->ends_on->toDateString()) {
            throw ValidationException::withMessages(['starts_on' => __('A term must be inside its year.')]);
        }

        if (Overlaps::term($year->id, $data['starts_on'], $data['ends_on'], $term?->id)) {
            throw ValidationException::withMessages(['starts_on' => __('Another term of this year already covers these dates.')]);
        }

        return ['name' => trim($data['name']), 'starts_on' => $data['starts_on'], 'ends_on' => $data['ends_on']];
    }

    /**
     * @return array<string, mixed>
     */
    private function present(AcademicYear $year): array
    {
        return [
            'id' => $year->ulid,
            'name' => $year->name,
            'starts_on' => $year->starts_on->toDateString(),
            'ends_on' => $year->ends_on->toDateString(),
            'is_current' => $year->is_current,
            'archived' => $year->isArchived(),
            'terms' => $year->terms->map($this->presentTerm(...))->values(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function presentTerm(Term $term): array
    {
        return [
            'id' => $term->ulid,
            'name' => $term->name,
            'starts_on' => $term->starts_on->toDateString(),
            'ends_on' => $term->ends_on->toDateString(),
        ];
    }
}
