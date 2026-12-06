<?php

declare(strict_types=1);

namespace Modules\Homework\Http\Controllers;

use App\Access\Access;
use App\Files\PrivateFiles;
use App\Http\Controllers\Controller;
use App\Models\Membership;
use App\Models\StoredFile;
use App\Models\User;
use App\Settings\SchoolSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Modules\Academic\Models\Section;
use Modules\Academic\Models\Subject;
use Modules\Academic\Teaching;
use Modules\Homework\HomeworkBook;
use Modules\Homework\Models\Homework;
use Modules\Students\Families;
use Modules\Students\Models\Student;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Homework: staff post and see it; students and parents see their own (D138–D140). */
final class HomeworkController extends Controller
{
    private const PER_PAGE = 30;

    public function __construct(
        private readonly HomeworkBook $book,
        private readonly Families $families,
        private readonly PrivateFiles $files,
        private readonly Teaching $teaching,
        private readonly SchoolSettings $settings,
        private readonly Access $access,
    ) {}

    public function options(Request $request): JsonResponse
    {
        return response()->json(['sections' => $this->book->options($this->currentUser($request))
            ->map(fn (array $o): array => ['id' => $o['section']->ulid, 'name' => $o['section']->label(),
                'subjects' => $o['subjects']->map(fn (Subject $s): array => ['id' => $s->ulid, 'name' => $s->name])->values()->all()])
            ->values()->all()]);
    }

    /** Staff list: all (homework.manage) or the sections the person teaches and what they posted. */
    public function index(Request $request): JsonResponse
    {
        $user = $this->currentUser($request);
        $data = $request->validate(['section' => ['nullable', 'string', 'max:30'], 'page' => ['nullable', 'integer', 'min:1', 'max:100000']]);
        $page = (int) ($data['page'] ?? 1);
        $query = Homework::query()->with(['section.schoolClass', 'subject']);

        if (! $this->book->manages($user)) {
            $membership = $this->access->membership($user)?->id;
            $query->where(fn ($q) => $q->whereIn('section_id', $this->teaching->sectionsOf($membership))->orWhere('posted_by', $membership ?? 0));
        }

        if (isset($data['section'])) {
            $query->where('section_id', Section::query()->where('ulid', $data['section'])->value('id') ?? 0);
        }

        $list = $query->orderByDesc('due_on')->orderByDesc('id')->forPage($page, self::PER_PAGE + 1)->get();

        return response()->json(['more' => $list->count() > self::PER_PAGE, 'data' => $this->present($list->take(self::PER_PAGE), $user)]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'sections' => ['required', 'array', 'min:1', 'max:20'], 'sections.*' => ['string', 'max:30'],
            'subject' => ['nullable', 'string', 'max:30'],
            'title' => ['required', 'string', 'max:120'],
            'details' => ['nullable', 'string', 'max:3000'],
            'due_on' => ['required', 'date_format:Y-m-d'],
            'file' => ['nullable', 'file', 'max:5120'],
        ]);
        $title = trim((string) $data['title']);
        $title !== '' || throw ValidationException::withMessages(['title' => __('Write a title.')]);
        $details = trim((string) ($data['details'] ?? ''));
        $file = $request->file('file');
        $made = $this->book->post($this->currentUser($request), ['sections' => array_values(array_map(strval(...), (array) $data['sections'])),
            'subject' => isset($data['subject']) ? (string) $data['subject'] : null, 'title' => $title, 'details' => $details === '' ? null : $details,
            'due_on' => (string) $data['due_on']], $file instanceof UploadedFile ? $file : null);

        return response()->json(['count' => count($made)], 201);
    }

    public function destroy(Request $request, Homework $homework): JsonResponse
    {
        $this->book->mayDelete($this->currentUser($request), $homework) || abort(403);
        $homework->delete();

        return response()->json(['ok' => true]);
    }

    public function file(Request $request, Homework $homework): StreamedResponse
    {
        $this->book->canSee($this->currentUser($request), $homework) || abort(404);
        $file = $homework->stored_file_id === null ? null : StoredFile::query()->find($homework->stored_file_id);

        return $file === null ? abort(404) : $this->files->download($file, $file->original_name);
    }

    /** Portal: one student's homework (the student or their parents). */
    public function portal(Request $request, Student $student): JsonResponse
    {
        $user = $this->currentUser($request);
        $this->families->mayView($user, $student->id) || abort(404);

        return response()->json(['data' => $this->present($this->book->forStudent($student), $user)]);
    }

    public function settings(): JsonResponse
    {
        return response()->json(['reminder_hour' => $this->settings->int('homework.reminder_hour')]);
    }

    public function saveSettings(Request $request): JsonResponse
    {
        $data = $request->validate(['reminder_hour' => ['required', 'integer', 'min:0', 'max:23']]);
        $this->settings->update(['homework.reminder_hour' => (int) $data['reminder_hour']]);

        return $this->settings();
    }

    /**
     * @param  Collection<int, Homework>  $list
     * @return list<array<string, mixed>>
     */
    private function present(Collection $list, User $user): array
    {
        $posters = Membership::withTrashed()->with('user:id,name')->whereIn('id', $list->pluck('posted_by')->filter())->get()
            ->mapWithKeys(fn (Membership $m): array => [$m->id => (string) ($m->user->name ?? '')]);

        return array_values($list->map(fn (Homework $h): array => [
            'id' => $h->ulid, 'title' => $h->title, 'details' => $h->details, 'subject' => $h->subject?->name, 'section' => $h->section?->label(),
            'set_on' => $h->set_on->toDateString(), 'due_on' => $h->due_on->toDateString(), 'has_file' => $h->stored_file_id !== null,
            'file_name' => $h->stored_file_id === null ? null : StoredFile::query()->whereKey($h->stored_file_id)->value('original_name'),
            'by' => $posters[$h->posted_by ?? 0] ?? null, 'can_delete' => $this->book->mayDelete($user, $h),
        ])->all());
    }
}
