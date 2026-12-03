<?php

declare(strict_types=1);

namespace Modules\Messages\Http\Controllers;

use App\Access\Access;
use App\Http\Controllers\Controller;
use App\Models\Membership;
use App\Models\User;
use App\Settings\SchoolSettings;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Messages\Inbox;
use Modules\Messages\Models\Conversation;
use Modules\Messages\Models\ConversationMessage;
use Modules\Messages\Models\ConversationRead;
use Modules\Messages\OfficeHours;
use Modules\Students\Models\Guardian;
use Modules\Students\Models\Student;
use Modules\Students\Models\StudentGuardian;

/** Parent ↔ school messages (D120, D130–D133). */
final class MessageController extends Controller
{
    private const PER_PAGE = 30;

    public function __construct(
        private readonly Inbox $inbox,
        private readonly OfficeHours $hours,
        private readonly Access $access,
        private readonly SchoolSettings $settings,
    ) {}

    /** What this person can do here, and the office hours. */
    public function info(Request $request): JsonResponse
    {
        $user = $this->currentUser($request);

        return response()->json([
            'parent' => $this->inbox->isParent($user),
            'office' => $this->inbox->isOffice($user),
            'teacher' => $this->inbox->isTeacher($user),
            'view_all' => $this->access->can($user, 'messages.view_all'),
            'teachers_on' => $this->inbox->teachersOn(),
            'hours' => ['days' => $this->hours->days(), 'from' => $this->hours->from(), 'to' => $this->hours->to(),
                'open_now' => $this->hours->isOpen(CarbonImmutable::now())],
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $user = $this->currentUser($request);
        $page = max(1, (int) $request->integer('page', 1));
        $list = $this->inbox->visible($user, $request->boolean('all'))->orderByDesc('last_message_at')->orderByDesc('id')
            ->forPage($page, self::PER_PAGE + 1)->get();
        $shown = $list->take(self::PER_PAGE);
        $last = ConversationMessage::query()->whereIn('conversation_id', $shown->pluck('id'))->selectRaw('conversation_id, max(id) as last_id')
            ->groupBy('conversation_id')->pluck('last_id', 'conversation_id');
        $authors = ConversationMessage::query()->whereIn('id', $last->values())->pluck('user_id', 'id');
        $reads = ConversationRead::query()->where('user_id', $user->id)->whereIn('conversation_id', $shown->pluck('id'))
            ->pluck('last_read_message_id', 'conversation_id');
        $names = $this->names($shown);

        return response()->json([
            'more' => $list->count() > self::PER_PAGE,
            'data' => $shown->map(function (Conversation $c) use ($user, $last, $authors, $reads, $names): array {
                $lastId = (int) ($last[$c->id] ?? 0);

                return $this->summary($c, $user, $names) + [
                    'unread' => $lastId > (int) ($reads[$c->id] ?? 0) && (int) ($authors[$lastId] ?? 0) !== $user->id,
                ];
            })->values()->all(),
        ]);
    }

    public function show(Request $request, Conversation $conversation): JsonResponse
    {
        $user = $this->currentUser($request);
        $this->inbox->canRead($conversation, $user) || abort(404);
        $messages = ConversationMessage::query()->where('conversation_id', $conversation->id)->orderBy('id')->get();
        $people = User::query()->whereIn('id', $messages->pluck('user_id')->unique())->pluck('name', 'id');
        $this->inbox->markRead($conversation, $user);

        return response()->json($this->summary($conversation, $user, $this->names(collect([$conversation]))) + [
            'messages' => $messages->map(fn (ConversationMessage $m): array => ['id' => $m->id, 'from' => (string) ($people[$m->user_id] ?? ''),
                'mine' => $m->user_id === $user->id, 'body' => $m->body, 'at' => $m->created_at->toIso8601String()])->values()->all(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'to' => ['required', Rule::in(['office', 'teacher', 'parent'])],
            'id' => ['nullable', 'string', 'max:30'],
            'student' => ['nullable', 'string', 'max:30'],
            'subject' => ['required', 'string', 'max:120'],
            'body' => ['required', 'string', 'max:2000'],
        ]);
        [$subject, $body] = [trim((string) $data['subject']), trim((string) $data['body'])];
        $subject !== '' && $body !== '' || throw ValidationException::withMessages(['body' => __('Write a subject and a message.')]);

        $conversation = $this->inbox->start($this->currentUser($request), ['to' => (string) $data['to'], 'id' => isset($data['id']) ? (string) $data['id'] : null,
            'student' => isset($data['student']) ? (string) $data['student'] : null, 'subject' => $subject, 'body' => $body]);

        return response()->json(['id' => $conversation->ulid], 201);
    }

    public function reply(Request $request, Conversation $conversation): JsonResponse
    {
        $user = $this->currentUser($request);
        $this->inbox->canRead($conversation, $user) || abort(404);
        $data = $request->validate(['body' => ['required', 'string', 'max:2000']]);
        $body = trim((string) $data['body']);
        $body !== '' || throw ValidationException::withMessages(['body' => __('Write a message.')]);
        $this->inbox->reply($conversation, $user, $body);

        return $this->show($request, $conversation);
    }

    /** Whom this person may start a conversation with. */
    public function contacts(Request $request): JsonResponse
    {
        $user = $this->currentUser($request);
        $data = $request->validate(['q' => ['nullable', 'string', 'max:60']]);
        $out = ['children' => [], 'teachers' => [], 'parents' => []];

        if ($this->inbox->isParent($user)) {
            $children = Student::query()->whereIn('id', $this->inbox->childrenOf($user))->orderBy('first_name')->get(['id', 'ulid', 'first_name', 'last_name']);
            $out['children'] = $children->map(fn (Student $s): array => ['id' => $s->ulid, 'name' => trim($s->first_name.' '.$s->last_name)])->values()->all();
            $teachers = $this->inbox->teachersOf($user);
            $people = Membership::query()->with('user:id,name')->whereIn('id', array_keys($teachers))->get();
            $out['teachers'] = $people->map(fn (Membership $m): array => ['id' => $m->ulid, 'name' => (string) ($m->user->name ?? ''),
                'children' => $children->whereIn('id', $teachers[$m->id])->pluck('ulid')->values()->all()])->sortBy('name')->values()->all();
        }

        $q = trim((string) ($data['q'] ?? ''));

        if (mb_strlen($q) >= 2 && ($this->inbox->isOffice($user) || $this->inbox->isTeacher($user))) {
            $term = '%'.str_replace(['%', '_'], ['\%', '\_'], $q).'%';
            $query = Guardian::query()->whereNotNull('user_id')->where(fn ($g) => $g->where('first_name', 'like', $term)->orWhere('last_name', 'like', $term));

            if (! $this->inbox->isOffice($user)) {
                $query->whereIn('id', StudentGuardian::query()->whereIn('student_id', $this->inbox->taughtStudents($user)->select('student_id'))
                    ->select('guardian_id'));
            }

            $out['parents'] = $query->with('studentLinks.student')->orderBy('last_name')->limit(20)->get()
                ->map(fn (Guardian $g): array => ['id' => $g->ulid, 'name' => trim($g->first_name.' '.$g->last_name),
                    'children' => $g->studentLinks->map(fn ($l): string => trim(($l->student->first_name ?? '').' '.($l->student->last_name ?? '')))
                        ->filter()->values()->all()])->values()->all();
        }

        return response()->json($out);
    }

    public function settings(): JsonResponse
    {
        return response()->json(['parent_teacher' => $this->inbox->teachersOn(), 'days' => $this->hours->days(),
            'from' => $this->hours->from(), 'to' => $this->hours->to()]);
    }

    public function saveSettings(Request $request): JsonResponse
    {
        $data = $request->validate([
            'parent_teacher' => ['required', 'boolean'],
            'days' => ['present', 'array', 'max:7'], 'days.*' => ['integer', 'distinct', 'min:1', 'max:7'],
            'from' => ['required', 'date_format:H:i'], 'to' => ['required', 'date_format:H:i', 'after:from'],
        ]);
        $days = array_map(intval(...), (array) $data['days']);
        sort($days);
        $this->settings->update(['messages.parent_teacher' => (bool) $data['parent_teacher'], 'messages.hours_days' => $days,
            'messages.hours_from' => (string) $data['from'], 'messages.hours_to' => (string) $data['to']]);

        return $this->settings();
    }

    /**
     * @param  iterable<Conversation>  $conversations
     * @return array{users: array<int, string>, staff: array<int, string>, students: array<int, string>}
     */
    private function names(iterable $conversations): array
    {
        $list = collect($conversations);
        $staff = Membership::withTrashed()->with('user:id,name')->whereIn('id', $list->pluck('staff_membership_id')->filter())->get()
            ->mapWithKeys(fn (Membership $m): array => [$m->id => (string) ($m->user->name ?? '')])->all();

        return [
            'users' => User::query()->whereIn('id', $list->pluck('parent_user_id'))->pluck('name', 'id')->map(fn ($n): string => (string) $n)->all(),
            'staff' => $staff,
            'students' => Student::withTrashed()->whereIn('id', $list->pluck('student_id')->filter())->get(['id', 'first_name', 'last_name'])
                ->mapWithKeys(fn (Student $s): array => [$s->id => trim($s->first_name.' '.$s->last_name)])->all(),
        ];
    }

    /**
     * @param  array{users: array<int, string>, staff: array<int, string>, students: array<int, string>}  $names
     * @return array<string, mixed>
     */
    private function summary(Conversation $c, User $user, array $names): array
    {
        $school = $c->to_office ? (string) __('The office') : ($names['staff'][$c->staff_membership_id ?? 0] ?? '');

        return [
            'id' => $c->ulid,
            'subject' => $c->subject,
            'parent' => $names['users'][$c->parent_user_id] ?? '',
            'school_side' => $school,
            'to_office' => $c->to_office,
            'student' => $c->student_id === null ? null : ($names['students'][$c->student_id] ?? null),
            'last_message_at' => $c->last_message_at->toIso8601String(),
            'mine' => $c->parent_user_id === $user->id,
            'can_reply' => $this->inbox->canReply($c, $user),
        ];
    }
}
