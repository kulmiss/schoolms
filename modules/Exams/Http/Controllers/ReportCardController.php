<?php

declare(strict_types=1);

namespace Modules\Exams\Http\Controllers;

use App\Access\Access;
use App\Fees\FeeLock;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Pdf\PdfRenderer;
use App\Schools\SchoolDates;
use App\Settings\SchoolSettings;
use App\Tenancy\CurrentSchool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Modules\Academic\Models\AcademicYear;
use Modules\Academic\Models\Section;
use Modules\Academic\Models\Term;
use Modules\Exams\Models\ReportCard;
use Modules\Exams\ReportCards;
use Modules\Students\StudentScope;

/**
 * Report cards of a section for a term (term=…) or a year (year=…): list, prepare,
 * comments, approve / open again / publish, and the PDF.
 */
final class ReportCardController extends Controller
{
    public const TEMPLATES = ['classic', 'modern', 'compact'];

    public function __construct(
        private readonly ReportCards $cards,
        private readonly Access $access,
        private readonly StudentScope $scope,
        private readonly CurrentSchool $context,
        private readonly FeeLock $feeLock,
        private readonly PdfRenderer $pdf,
        private readonly SchoolSettings $settings,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $user = $this->currentUser($request);
        [$section, $year, $term] = $this->target($request, $user);

        return response()->json($this->present($user, $section, $year, $term));
    }

    public function prepare(Request $request): JsonResponse
    {
        $user = $this->currentUser($request);
        [$section, $year, $term] = $this->target($request, $user);
        $this->cards->mayComment($user, $section) || abort(403);
        $this->cards->prepare($section, $year, $term);

        return response()->json($this->present($user, $section, $year, $term));
    }

    public function comment(Request $request, ReportCard $card): JsonResponse
    {
        $user = $this->currentUser($request);
        $data = $request->validate([
            'teacher_comment' => ['sometimes', 'nullable', 'string', 'max:600'],
            'principal_comment' => ['sometimes', 'nullable', 'string', 'max:600'],
        ]);
        $section = Section::query()->findOrFail($card->section_id);

        if (array_key_exists('teacher_comment', $data) && ! $this->cards->mayComment($user, $section)
            || array_key_exists('principal_comment', $data) && ! $this->cards->mayDecide($user, $section)) {
            abort(403);
        }

        $this->cards->comment($card, $data);

        return response()->json(['id' => $card->ulid, 'teacher_comment' => $card->teacher_comment, 'principal_comment' => $card->principal_comment]);
    }

    public function approve(Request $request): JsonResponse
    {
        return $this->decide($request, fn (User $u, Section $s, AcademicYear $y, ?Term $t) => $this->cards->approve($u, $s, $y, $t));
    }

    public function reopen(Request $request): JsonResponse
    {
        return $this->decide($request, fn (User $u, Section $s, AcademicYear $y, ?Term $t) => $this->cards->reopen($s, $y, $t));
    }

    public function publish(Request $request): JsonResponse
    {
        return $this->decide($request, fn (User $u, Section $s, AcademicYear $y, ?Term $t) => $this->cards->publish($u, $s, $y, $t));
    }

    /** The PDF: one card (card=…) or the whole section, in the school's template and paper. */
    public function pdf(Request $request): Response
    {
        $user = $this->currentUser($request);
        [$section, $year, $term] = $this->target($request, $user);
        $only = $request->query('card');
        $cards = $this->cards->cards($section, $year, $term)->when(is_string($only) && $only !== '', fn ($c) => $c->where('ulid', $only))->values();

        if ($cards->isEmpty()) {
            abort(404);
        }

        $school = $this->context->get() ?? abort(403);
        $template = (string) $this->settings->get('exams.report_template');
        $paper = (string) $this->settings->get('exams.paper');
        $dates = fn (string $iso): string => SchoolDates::day($school, $iso);
        $pages = array_values($cards->map(fn (ReportCard $card): string => view('exams::report-cards.card',
            ['c' => $this->cards->content($card), 'template' => $template, 'dates' => $dates])->render())->all());
        $name = Str::slug(str_replace('/', ' ', ($cards->count() === 1 ? ($cards->first()?->student?->fullName() ?? 'card') : $section->label()).' '.$this->cards->periodName($year, $term)));

        return response($this->pdf->render($pages, $paper === 'Letter' ? 'Letter' : 'A4', (string) __('Report cards')), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$name.'.pdf"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * @param  callable(User, Section, AcademicYear, ?Term): int  $work
     */
    private function decide(Request $request, callable $work): JsonResponse
    {
        $user = $this->currentUser($request);
        [$section, $year, $term] = $this->target($request, $user);
        $this->cards->mayDecide($user, $section) || abort(403);
        $work($user, $section, $year, $term);

        return response()->json($this->present($user, $section, $year, $term));
    }

    /**
     * @return array{0: Section, 1: AcademicYear, 2: Term|null}
     */
    private function target(Request $request, User $user): array
    {
        $data = $request->validate([
            'section' => ['required', 'string'],
            'term' => ['required_without:year', 'nullable', 'string'],
            'year' => ['required_without:term', 'nullable', 'string'],
        ]);
        $section = Section::query()->with('schoolClass')->where('ulid', $data['section'])->firstOrFail();
        $term = isset($data['term']) ? Term::query()->where('ulid', $data['term'])->firstOrFail() : null;
        $year = $term !== null ? AcademicYear::query()->findOrFail($term->academic_year_id) : AcademicYear::query()->where('ulid', (string) $data['year'])->firstOrFail();

        if (! $this->access->can($user, 'exams.manage', $section->branch_id) && ! $this->scope->seesAll($user)
            && ! in_array($section->id, $this->scope->sectionIds($user), true)) {
            abort(404);
        }

        return [$section, $year, $term];
    }

    /**
     * @return array<string, mixed>
     */
    private function present(User $user, Section $section, AcademicYear $year, ?Term $term): array
    {
        $cards = $this->cards->cards($section, $year, $term);
        $results = $cards->isEmpty() ? null : $this->cards->resultsFor($section, $year, $term);
        $school = $this->context->get() ?? abort(403);
        $held = $this->feeLock->lockedMany($school, array_values(array_map(intval(...), $cards->pluck('student_id')->all())));

        return [
            'section' => ['id' => $section->ulid, 'label' => $section->label()],
            'period' => $this->cards->periodName($year, $term),
            'archived' => $year->archived_at !== null,
            'may' => ['comment' => $this->cards->mayComment($user, $section), 'decide' => $this->cards->mayDecide($user, $section)],
            'counts' => ['draft' => $cards->where('status', 'draft')->count(), 'approved' => $cards->where('status', 'approved')->count(),
                'published' => $cards->where('status', 'published')->count()],
            'cards' => $cards->map(function (ReportCard $c) use ($results, $held): array {
                $row = $results === null || $c->student === null ? null : ReportCards::rowOf($results, $c->student->ulid);

                return [
                    'id' => $c->ulid,
                    'student' => ['id' => $c->student?->ulid, 'name' => $c->student?->fullName(), 'number' => $c->student?->student_no],
                    'status' => $c->status,
                    'teacher_comment' => $c->teacher_comment,
                    'principal_comment' => $c->principal_comment,
                    // Frozen cards show their frozen numbers.
                    'average' => $c->snapshot['average'] ?? $row['average'] ?? null,
                    'grade' => $c->snapshot['grade'] ?? $row['grade'] ?? null,
                    'rank' => $c->snapshot !== null ? $c->snapshot['rank'] : ($row['rank'] ?? null),
                    // Fee lock: held from the parent and the student until paid (Phase 5 fees).
                    'held' => $held[$c->student_id] ?? false,
                ];
            })->values()->all(),
        ];
    }
}
