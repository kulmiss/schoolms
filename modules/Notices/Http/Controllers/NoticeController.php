<?php

declare(strict_types=1);

namespace Modules\Notices\Http\Controllers;

use App\Access\Access;
use App\Files\PrivateFiles;
use App\Http\Controllers\Controller;
use App\Models\Membership;
use App\Models\StoredFile;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Modules\Academic\Models\SchoolClass;
use Modules\Academic\Models\Section;
use Modules\Notices\Audience;
use Modules\Notices\Models\Notice;
use Modules\Notices\Models\NoticeGroup;
use Modules\Notices\Models\NoticeRecipient;
use Modules\Notices\NoticeBoard;
use Modules\Students\Enrollments;
use Modules\Students\Models\Enrollment;
use Modules\Students\Models\Guardian;
use Modules\Students\Models\StudentGuardian;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Notices: my inbox, sending, read receipts, sending again to unread (D126–D129). */
final class NoticeController extends Controller
{
    private const PER_PAGE = 20;

    public function __construct(
        private readonly NoticeBoard $board,
        private readonly Access $access,
        private readonly PrivateFiles $files,
    ) {}

    /** Notices sent to me, newest first. */
    public function index(Request $request): JsonResponse
    {
        $user = $this->currentUser($request);
        $page = max(1, (int) $request->integer('page', 1));
        $mine = NoticeRecipient::query()->where('user_id', $user->id);
        $rows = (clone $mine)->orderByDesc('notice_id')->forPage($page, self::PER_PAGE + 1)->get(['notice_id', 'read_at']);
        $notices = Notice::query()->whereIn('id', $rows->pluck('notice_id'))->get()->keyBy('id');
        $senders = $this->senders($notices->pluck('sent_by')->filter()->all());

        return response()->json([
            'unread' => (clone $mine)->whereNull('read_at')->count(),
            'more' => $rows->count() > self::PER_PAGE,
            'data' => $rows->take(self::PER_PAGE)->map(function (NoticeRecipient $r) use ($notices, $senders): array {
                $notice = $notices->get($r->notice_id) ?? throw new \LogicException('Notice missing.');

                return $this->summary($notice, $senders) + ['read' => $r->read_at !== null];
            })->values()->all(),
        ]);
    }

    /** Notices I sent (people who see every notice: all of them), with how many read them. */
    public function sent(Request $request): JsonResponse
    {
        $user = $this->currentUser($request);
        $page = max(1, (int) $request->integer('page', 1));
        $all = $this->access->can($user, 'notices.view_all');
        $query = Notice::query()->when(! $all, fn ($q) => $q->where('sent_by', $this->access->membership($user)->id ?? 0));
        $notices = $query->with('targets')->orderByDesc('id')->forPage($page, self::PER_PAGE + 1)->get();
        $read = NoticeRecipient::query()->whereIn('notice_id', $notices->pluck('id'))->whereNotNull('read_at')
            ->selectRaw('notice_id, count(*) as n')->groupBy('notice_id')->pluck('n', 'notice_id');
        $senders = $this->senders($notices->pluck('sent_by')->filter()->all());

        return response()->json([
            'all' => $all,
            'more' => $notices->count() > self::PER_PAGE,
            'data' => $notices->take(self::PER_PAGE)->map(fn (Notice $n): array => $this->summary($n, $senders) + [
                'recipients' => $n->recipients, 'read' => (int) ($read[$n->id] ?? 0),
                'to' => $n->targets->pluck('label')->values()->all(),
            ])->values()->all(),
        ]);
    }

    public function show(Request $request, Notice $notice): JsonResponse
    {
        $user = $this->currentUser($request);
        $this->board->canOpen($notice, $user) || abort(404);
        $this->board->read($notice, $user);
        $manage = $this->board->canManage($notice, $user);
        $notice->load('targets');

        return response()->json($this->summary($notice, $this->senders([$notice->sent_by])) + [
            'body' => $notice->body,
            'file_name' => $notice->stored_file_id === null ? null : StoredFile::query()->whereKey($notice->stored_file_id)->value('original_name'),
            'to' => $notice->targets->pluck('label')->values()->all(),
            'manage' => $manage,
            'stats' => $manage ? ['recipients' => $notice->recipients,
                'read' => NoticeRecipient::query()->where('notice_id', $notice->id)->whereNotNull('read_at')->count(),
                'reminded_at' => $notice->reminded_at?->toIso8601String()] : null,
        ]);
    }

    /** Who got it and who read it (sender and people who see every notice). Unread first. */
    public function readers(Request $request, Notice $notice): JsonResponse
    {
        $this->board->canManage($notice, $this->currentUser($request)) || abort(403);
        $rows = NoticeRecipient::query()->where('notice_id', $notice->id)->orderByRaw('read_at is not null')->orderBy('id')->limit(2000)
            ->get(['user_id', 'as', 'read_at']);
        $names = User::query()->whereIn('id', $rows->pluck('user_id'))->pluck('name', 'id');

        return response()->json(['data' => $rows->map(fn (NoticeRecipient $r): array => ['name' => (string) ($names[$r->user_id] ?? ''),
            'as' => $r->as, 'read_at' => $r->read_at?->toIso8601String()])->values()->all()]);
    }

    public function file(Request $request, Notice $notice): StreamedResponse
    {
        $this->board->canOpen($notice, $this->currentUser($request)) || abort(404);
        $file = $notice->stored_file_id === null ? null : StoredFile::query()->find($notice->stored_file_id);

        return $file === null ? abort(404) : $this->files->download($file, $file->original_name);
    }

    public function remind(Request $request, Notice $notice): JsonResponse
    {
        $this->board->canManage($notice, $this->currentUser($request)) || abort(403);

        return response()->json(['sent' => $this->board->remind($notice)]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'body' => ['required', 'string', 'max:5000'],
            'to_parents' => ['required', 'boolean'],
            'to_students' => ['required', 'boolean'],
            'to_staff' => ['required', 'boolean'],
            'targets' => ['required', 'array', 'min:1', 'max:50'],
            'targets.*.kind' => ['required', Rule::in(Audience::KINDS)],
            'targets.*.id' => ['nullable', 'string', 'max:30'],
            'file' => ['nullable', 'file', 'max:5120'],
        ]);
        $title = trim((string) $data['title']);
        $body = trim((string) $data['body']);

        if ($title === '' || $body === '') {
            return response()->json(['message' => __('Write a title and the notice.'), 'errors' => ['title' => [__('Write a title and the notice.')]]], 422);
        }

        $file = $request->file('file');
        $notice = $this->board->send($this->currentUser($request), [
            'title' => $title, 'body' => $body,
            'to_parents' => (bool) $data['to_parents'], 'to_students' => (bool) $data['to_students'], 'to_staff' => (bool) $data['to_staff'],
            'targets' => array_values(array_map(fn (array $t): array => ['kind' => (string) $t['kind'], 'id' => isset($t['id']) ? (string) $t['id'] : null],
                (array) $data['targets'])),
        ], $file instanceof UploadedFile ? $file : null);

        return response()->json(['id' => $notice->ulid, 'recipients' => $notice->recipients], 201);
    }

    /** What this person may send to: every class (office) or only the sections they teach. */
    public function options(Request $request): JsonResponse
    {
        $user = $this->currentUser($request);
        $all = $this->board->sendsToAll($user);
        $own = $all ? null : $this->board->ownSections($user);
        $classes = SchoolClass::query()->with(['sections' => fn ($q) => $q->when($own !== null, fn ($s) => $s->whereIn('id', $own))->orderBy('name')])
            ->orderBy('sort')->orderBy('name')->get()
            ->filter(fn (SchoolClass $c): bool => $c->sections->isNotEmpty() || $all);

        return response()->json([
            'all' => $all,
            'classes' => $classes->map(fn (SchoolClass $c): array => ['id' => $c->ulid, 'name' => $c->name,
                'sections' => $c->sections->map(fn (Section $s): array => ['id' => $s->ulid, 'name' => $s->name])->values()->all()])->values()->all(),
            'groups' => $all ? NoticeGroup::query()->orderBy('name')->get()->map(fn (NoticeGroup $g): array => ['id' => $g->ulid, 'name' => $g->name])
                ->values()->all() : [],
        ]);
    }

    /** Parents with an account to send one notice to (teachers: parents of children they teach). */
    public function parents(Request $request): JsonResponse
    {
        $data = $request->validate(['q' => ['required', 'string', 'min:2', 'max:60']]);
        $user = $this->currentUser($request);
        $term = '%'.str_replace(['%', '_'], ['\%', '\_'], trim((string) $data['q'])).'%';
        $query = Guardian::query()->whereNotNull('user_id')
            ->where(fn ($q) => $q->where('first_name', 'like', $term)->orWhere('last_name', 'like', $term));

        if (! $this->board->sendsToAll($user)) {
            $year = Enrollments::currentYear();
            $students = Enrollment::query()->where('academic_year_id', $year->id ?? 0)->whereIn('section_id', $this->board->ownSections($user))
                ->whereNull('ends_on')->select('student_id');
            $query->whereIn('id', StudentGuardian::query()->whereIn('student_id', $students)->select('guardian_id'));
        }

        $guardians = $query->with('studentLinks.student')->orderBy('last_name')->orderBy('first_name')->limit(20)->get();

        return response()->json(['data' => $guardians->map(fn (Guardian $g): array => ['id' => $g->ulid, 'name' => trim($g->first_name.' '.$g->last_name),
            'children' => $g->studentLinks->map(fn ($l): string => trim(($l->student->first_name ?? '').' '.($l->student->last_name ?? '')))
                ->filter()->values()->all()])->values()->all()]);
    }

    /**
     * @param  array<int, string>  $senders
     * @return array<string, mixed>
     */
    private function summary(Notice $notice, array $senders): array
    {
        return ['id' => $notice->ulid, 'title' => $notice->title, 'excerpt' => mb_strimwidth($notice->body, 0, 160, '…'),
            'sent_at' => $notice->sent_at->toIso8601String(), 'from' => $senders[$notice->sent_by ?? 0] ?? null, 'has_file' => $notice->stored_file_id !== null];
    }

    /**
     * @param  array<int, int|null>  $memberships
     * @return array<int, string> membership id => name
     */
    private function senders(array $memberships): array
    {
        $ids = array_values(array_filter($memberships, fn (?int $id): bool => $id !== null));

        return Membership::withTrashed()->with('user:id,name')->whereIn('id', $ids)->get()
            ->mapWithKeys(fn (Membership $m): array => [$m->id => (string) ($m->user->name ?? '')])->all();
    }
}
