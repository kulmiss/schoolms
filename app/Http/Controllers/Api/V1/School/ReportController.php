<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\School;

use App\Http\Controllers\Controller;
use App\Models\School;
use App\Reports\ReportCatalog;
use App\Reports\ReportColumn;
use App\Reports\ReportDefinition;
use App\Reports\ReportExporter;
use App\Reports\ReportFilters;
use App\Tenancy\CurrentSchool;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Academic\Models\Section;

/** Ready-made reports: the list, one on screen, one as CSV, Excel or PDF. */
final class ReportController extends Controller
{
    /** Longest date range a report may cover. */
    public const MAX_DAYS = 366;

    public function __construct(private readonly ReportCatalog $catalog, private readonly ReportExporter $exporter, private readonly CurrentSchool $context) {}

    public function index(Request $request): JsonResponse
    {
        $user = $this->currentUser($request);
        $reports = $this->catalog->for($this->school(), $user);
        $needsSections = collect($reports)->contains(fn (ReportDefinition $r): bool => in_array('section', $r->filters(), true));

        return response()->json([
            'data' => collect($reports)->map(fn (ReportDefinition $r): array => ['key' => $r->key(), 'title' => $r->title(),
                'description' => $r->description(), 'filters' => $r->filters()])->values()->all(),
            'sections' => $needsSections ? Section::query()->with('schoolClass')->get()
                ->sortBy(fn (Section $s): array => [$s->schoolClass->sort ?? 0, $s->schoolClass->name ?? '', $s->name])
                ->map(fn (Section $s): array => ['id' => $s->ulid, 'name' => $s->label()])->values()->all() : [],
        ]);
    }

    public function show(Request $request, string $key): JsonResponse
    {
        [$report, $filters] = $this->prepare($request, $key);
        $table = $report->build($this->currentUser($request), $filters);

        return response()->json(['title' => $table->title, 'subtitle' => $table->subtitle,
            'columns' => array_map(fn (ReportColumn $c): array => ['label' => $c->label, 'type' => $c->type], $table->columns),
        ] + $this->exporter->screen($table, $this->school()));
    }

    public function download(Request $request, string $key): Response
    {
        $format = (string) $request->validate(['format' => ['required', 'in:'.implode(',', ReportExporter::FORMATS)]])['format'];
        [$report, $filters] = $this->prepare($request, $key);
        $table = $report->build($this->currentUser($request), $filters);
        $school = $this->school();
        $name = Str::slug($table->title.' '.CarbonImmutable::now($school->timezone)->toDateString()).'.'.$format;
        [$content, $type] = match ($format) {
            'csv' => [$this->exporter->csv($table, $school), 'text/csv; charset=UTF-8'],
            'xlsx' => [$this->exporter->xlsx($table, $school), 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
            default => [$this->exporter->pdf($table, $school), 'application/pdf'],
        };

        return response($content, 200, [
            'Content-Type' => $type,
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * @return array{0: ReportDefinition, 1: ReportFilters}
     */
    private function prepare(Request $request, string $key): array
    {
        $report = $this->catalog->for($this->school(), $this->currentUser($request))[$key] ?? abort(404);
        $range = in_array('range', $report->filters(), true);
        $data = $request->validate([
            'from' => [$range ? 'required' : 'prohibited', 'date_format:Y-m-d'],
            'to' => [$range ? 'required' : 'prohibited', 'date_format:Y-m-d', 'after_or_equal:from'],
            'section' => [in_array('section', $report->filters(), true) ? 'nullable' : 'prohibited', 'string', 'size:26'],
        ]);

        if ($range && CarbonImmutable::parse($data['from'])->diffInDays(CarbonImmutable::parse($data['to'])) >= self::MAX_DAYS) {
            throw ValidationException::withMessages(['to' => __('Choose at most one year.')]);
        }

        $section = null;

        if (isset($data['section'])) {
            $section = Section::query()->where('ulid', $data['section'])->value('id') ?? throw ValidationException::withMessages(['section' => __('This class was not found.')]);
        }

        return [$report, new ReportFilters($data['from'] ?? null, $data['to'] ?? null, $section === null ? null : (int) $section)];
    }

    private function school(): School
    {
        return $this->context->get() ?? abort(404);
    }
}
