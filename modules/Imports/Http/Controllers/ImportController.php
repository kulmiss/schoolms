<?php

declare(strict_types=1);

namespace Modules\Imports\Http\Controllers;

use App\Access\Access;
use App\Activity\ActivityLog;
use App\Features\Features;
use App\Http\Controllers\Controller;
use App\Imports\ImportColumn;
use App\Imports\Importer;
use App\Imports\ImportRegistry;
use App\Imports\ImportValues;
use App\Imports\RowCheck;
use App\Imports\SpreadsheetReader;
use App\Imports\TemplateWriter;
use App\Models\School;
use App\Models\User;
use App\Tenancy\CurrentSchool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Imports\Models\ImportBatch;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Import from Excel/CSV (D66): template → upload → preview with checks per row → run.
 * The run is all or nothing: if one row fails to save, nothing is saved.
 */
final class ImportController extends Controller
{
    public const MAX_ROWS = 2000;

    private const MAX_KB = 5120;

    public function __construct(
        private readonly ImportRegistry $registry,
        private readonly Access $access,
        private readonly Features $features,
        private readonly CurrentSchool $context,
        private readonly ActivityLog $activity,
    ) {}

    /** What this person may import, with the columns of each. */
    public function index(Request $request): JsonResponse
    {
        $user = $this->currentUser($request);

        return response()->json(['data' => array_map(fn (Importer $i): array => [
            'key' => $i->key(),
            'label' => __($i->label()),
            'max_rows' => self::MAX_ROWS,
            'columns' => array_map(fn (ImportColumn $c): array => [
                'key' => $c->key,
                'label' => __($c->label),
                'required' => $c->required,
                'example' => $c->example,
                'help' => $c->help === null ? null : __($c->help),
            ], $i->columns($user)),
        ], $this->usable($user))]);
    }

    public function template(Request $request, string $type): BinaryFileResponse
    {
        $importer = $this->importer($request, $type);
        $format = $request->query('format') === 'csv' ? 'csv' : 'xlsx';
        $path = app(TemplateWriter::class)->write($importer->columns($this->currentUser($request)), $format);

        return response()->download($path, $type.'-template.'.$format, [
            'Content-Type' => $format === 'csv' ? 'text/csv' : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'private, no-store',
        ])->deleteFileAfterSend();
    }

    /** Reads the file and checks every row. Nothing is saved yet. */
    public function upload(Request $request, string $type): JsonResponse
    {
        $user = $this->currentUser($request);
        $importer = $this->importer($request, $type);
        $request->validate(['file' => ['required', 'file', 'max:'.self::MAX_KB]]);
        $file = $request->file('file');
        $file instanceof UploadedFile || abort(422);

        $this->allowTime();
        $cells = app(SpreadsheetReader::class)->read((string) $file->getRealPath(), $file->getClientOriginalExtension(), self::MAX_ROWS);
        $columns = $importer->columns($user);
        [$lines, $rows, $ignored] = $this->mapRows($cells, $columns);

        // Old batches go away (personal data is never kept longer than needed).
        ImportBatch::query()->where('created_at', '<', now()->subHours(ImportBatch::KEEP_HOURS))->get()->each->delete();

        $batch = ImportBatch::query()->create([
            'type' => $type,
            'file_name' => mb_substr(basename(str_replace('\\', '/', $file->getClientOriginalName())), 0, 200),
            'rows' => ['lines' => $lines, 'rows' => $rows],
            'created_by' => $user->id,
        ]);

        return response()->json($this->preview($batch, $importer, $user, $ignored), 201);
    }

    public function show(Request $request, ImportBatch $batch): JsonResponse
    {
        $user = $this->currentUser($request);

        return response()->json($this->preview($this->own($batch, $user), $this->importer($request, $batch->type), $user, []));
    }

    public function run(Request $request, ImportBatch $batch): JsonResponse
    {
        $user = $this->currentUser($request);
        $batch = $this->own($batch, $user);
        $importer = $this->importer($request, $batch->type);
        $this->allowTime();
        $withDuplicates = $request->boolean('include_duplicates');

        // Decrypted once (each read of the attribute decrypts it all again).
        ['rows' => $rows, 'lines' => $lines] = $batch->rows;
        // Checked again: the school may have changed since the preview.
        $checks = $importer->check($rows, $user);
        $chosen = [];
        $skipped = ['errors' => 0, 'duplicates' => 0];

        foreach ($rows as $i => $row) {
            $check = $checks[$i];

            if (! $check->ok()) {
                $skipped['errors']++;
            } elseif ($check->duplicate !== null && ! $withDuplicates) {
                $skipped['duplicates']++;
            } else {
                $chosen[$i] = $row;
            }
        }

        if ($chosen === []) {
            throw ValidationException::withMessages(['rows' => __('There is nothing to import.')]);
        }

        $results = DB::transaction(function () use ($chosen, $lines, $importer, $user, $batch, $skipped): array {
            // One import at a time per school: plan limits are checked once for all rows, safely.
            $school = $this->context->get() ?? abort(403);
            School::query()->whereKey($school->id)->lockForUpdate()->first();
            $problem = $importer->checkRun(array_values($chosen), $user);

            if ($problem !== null) {
                abort(422, $problem);
            }

            $out = [];

            foreach ($chosen as $i => $row) {
                $out[] = ['line' => $lines[$i]] + $importer->save($row, $user);
            }

            $this->activity->record('import.completed', ['type' => 'import', 'id' => $batch->ulid, 'label' => $batch->file_name], [
                'kind' => ['new' => $batch->type],
                'imported' => ['new' => count($out)],
                'skipped' => ['new' => $skipped['errors'] + $skipped['duplicates']],
            ]);
            $batch->delete();

            return $out;
        }, 3);

        return response()->json([
            'imported' => count($results),
            'skipped_errors' => $skipped['errors'],
            'skipped_duplicates' => $skipped['duplicates'],
            'results' => $results,
        ]);
    }

    public function destroy(Request $request, ImportBatch $batch): JsonResponse
    {
        $this->own($batch, $this->currentUser($request))->delete();

        return response()->json(['ok' => true]);
    }

    /** Big files on slow shared hosting may need more than the usual 30 seconds. */
    private function allowTime(): void
    {
        if (function_exists('set_time_limit')) {
            @set_time_limit(300);
        }
    }

    /**
     * @return list<Importer>
     */
    private function usable(User $user): array
    {
        $school = $this->context->get() ?? abort(403);

        return array_values(array_filter($this->registry->all(), fn (Importer $i): bool => $this->features->enabled($i->module(), $school)
            && $this->access->can($user, $i->permission())));
    }

    private function importer(Request $request, string $type): Importer
    {
        $found = array_values(array_filter($this->usable($this->currentUser($request)), fn (Importer $i): bool => $i->key() === $type));

        return $found[0] ?? abort(404);
    }

    /** Only the person who uploaded a batch sees it (the rows are personal data). */
    private function own(ImportBatch $batch, User $user): ImportBatch
    {
        if ($batch->created_by !== $user->id || $batch->created_at === null || $batch->created_at->lt(now()->subHours(ImportBatch::KEEP_HOURS))) {
            abort(404);
        }

        return $batch;
    }

    /**
     * Matches the header row to the importer's columns (by key, or by the English column name).
     *
     * @param  list<list<string>>  $cells
     * @param  list<ImportColumn>  $columns
     * @return array{0: list<int>, 1: list<array<string, string|null>>, 2: list<string>}
     */
    private function mapRows(array $cells, array $columns): array
    {
        if ($cells === []) {
            throw ValidationException::withMessages(['file' => __('The file is empty.')]);
        }

        $known = [];

        foreach ($columns as $column) {
            $known[$column->key] = $column->key;
            $known[ImportValues::headerKey((string) __($column->label))] = $column->key;
        }

        $map = [];
        $ignored = [];

        foreach (array_shift($cells) as $index => $header) {
            $key = $known[ImportValues::headerKey($header)] ?? null;

            if ($key === null) {
                if (trim($header) !== '') {
                    $ignored[] = $header;
                }

                continue;
            }

            if (in_array($key, $map, true)) {
                throw ValidationException::withMessages(['file' => __('The column ":name" appears twice.', ['name' => $key])]);
            }

            $map[$index] = $key;
        }

        $missing = array_values(array_filter($columns, fn (ImportColumn $c): bool => $c->required && ! in_array($c->key, $map, true)));

        if ($missing !== []) {
            throw ValidationException::withMessages(['file' => __('These columns are missing: :list. Use the template.', [
                'list' => implode(', ', array_map(fn (ImportColumn $c): string => $c->key, $missing)),
            ])]);
        }

        if ($cells === []) {
            throw ValidationException::withMessages(['file' => __('The file has a header but no rows.')]);
        }

        $lines = [];
        $rows = [];

        foreach ($cells as $n => $line) {
            $row = array_fill_keys(array_map(fn (ImportColumn $c): string => $c->key, $columns), null);

            foreach ($map as $index => $key) {
                $value = trim($line[$index] ?? '');
                $row[$key] = $value === '' ? null : mb_substr($value, 0, 500);
            }

            $lines[] = $n + 2; // Spreadsheet line: 1 is the header.
            $rows[] = $row;
        }

        return [$lines, $rows, $ignored];
    }

    /**
     * @param  list<string>  $ignored
     * @return array<string, mixed>
     */
    private function preview(ImportBatch $batch, Importer $importer, User $user, array $ignored): array
    {
        // Decrypted once (each read of the attribute decrypts it all again).
        ['rows' => $rows, 'lines' => $lines] = $batch->rows;
        $checks = $importer->check($rows, $user);
        $ok = array_values(array_filter($rows, fn (array $r, int $i): bool => $checks[$i]->ok() && $checks[$i]->duplicate === null, ARRAY_FILTER_USE_BOTH));

        return [
            'id' => $batch->ulid,
            'type' => $batch->type,
            'file_name' => $batch->file_name,
            'ignored_columns' => $ignored,
            'columns' => array_map(fn (ImportColumn $c): array => ['key' => $c->key, 'label' => __($c->label)], $importer->columns($user)),
            'rows' => array_map(fn (array $row, int $i): array => [
                'line' => $lines[$i],
                'values' => $row,
                'errors' => $checks[$i]->errors,
                'duplicate' => $checks[$i]->duplicate,
                'notes' => $checks[$i]->notes,
            ], $rows, array_keys($rows)),
            'totals' => [
                'rows' => count($rows),
                'ready' => count($ok),
                'errors' => count(array_filter($checks, fn (RowCheck $c): bool => ! $c->ok())),
                'duplicates' => count(array_filter($checks, fn (RowCheck $c): bool => $c->ok() && $c->duplicate !== null)),
            ],
            'problem' => $ok === [] ? null : $importer->checkRun($ok, $user),
        ];
    }
}
