<?php

declare(strict_types=1);

namespace Modules\Messages;

use App\Access\Access;
use App\Activity\ActivityLog;
use App\Models\Membership;
use App\Models\User;
use App\Notify\Message;
use App\Notify\Notifier;
use App\Settings\SchoolSettings;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Academic\Teaching;
use Modules\Messages\Models\Conversation;
use Modules\Messages\Models\ConversationMessage;
use Modules\Messages\Models\ConversationRead;
use Modules\Students\Enrollments;
use Modules\Students\Models\Enrollment;
use Modules\Students\Models\Guardian;
use Modules\Students\Models\Student;
use Modules\Students\Models\StudentGuardian;

/**
 * Parent ↔ school messages (D120, D130–D133). A conversation is between one parent and the office
 * (a shared inbox: everyone with messages.office) or one teacher (when the school allows it; only
 * about students they teach). Leadership (messages.view_all) can read every conversation. Staff
 * alerts wait for office hours; parents are told at once.
 */
final class Inbox
{
    public const TO_PARENT = 'messages.to_parent';

    public const TO_STAFF = 'messages.to_staff';

    public function __construct(
        private readonly Access $access,
        private readonly SchoolSettings $settings,
        private readonly OfficeHours $hours,
        private readonly Notifier $notifier,
        private readonly Teaching $teaching,
        private readonly ActivityLog $activity,
    ) {}

    public function teachersOn(): bool
    {
        return $this->settings->bool('messages.parent_teacher');
    }

    public function isOffice(User $user): bool
    {
        return $this->access->can($user, 'messages.office');
    }

    public function isTeacher(User $user): bool
    {
        return $this->teachersOn() && $this->access->can($user, 'messages.teacher');
    }

    /**
     * The children of this person (as a parent with an account), not in the recycle bin.
     *
     * @return list<int> student ids
     */
    public function childrenOf(User $user): array
    {
        $guardians = Guardian::query()->where('user_id', $user->id)->select('id');

        return array_values(Student::query()->whereIn('id', StudentGuardian::query()->whereIn('guardian_id', $guardians)->select('student_id'))
            ->pluck('id')->map(intval(...))->all());
    }

    public function isParent(User $user): bool
    {
        return $this->childrenOf($user) !== [];
    }

    /**
     * Students placed now in the sections this staff member teaches.
     *
     * @return Builder<Enrollment>
     */
    public function taughtStudents(User $user): Builder
    {
        $year = Enrollments::currentYear();

        return Enrollment::query()->where('academic_year_id', $year->id ?? 0)
            ->whereIn('section_id', $this->teaching->sectionsOf($this->access->membership($user)?->id))->whereNull('ends_on');
    }

    /**
     * Teachers this parent may write to: they teach one of the parent's children now.
     *
     * @return array<int, list<int>> membership id => the children they teach
     */
    public function teachersOf(User $parent): array
    {
        if (! $this->teachersOn()) {
            return [];
        }

        $children = $this->childrenOf($parent);
        $year = Enrollments::currentYear();
        $placed = Enrollment::query()->where('academic_year_id', $year->id ?? 0)->whereIn('student_id', $children)->whereNull('ends_on')
            ->get(['student_id', 'section_id']);
        $teachers = $this->access->holders('messages.teacher');
        $out = [];

        foreach (Membership::query()->where('status', Membership::STATUS_ACTIVE)->whereIn('user_id', $teachers)->get(['id']) as $membership) {
            $sections = $this->teaching->sectionsOf($membership->id);
            $taught = array_values(array_unique($placed->whereIn('section_id', $sections)->pluck('student_id')->map(intval(...))->all()));

            if ($taught !== []) {
                $out[$membership->id] = $taught;
            }
        }

        return $out;
    }

    /**
     * @param  array{to: string, id: string|null, student: string|null, subject: string, body: string}  $data
     */
    public function start(User $by, array $data): Conversation
    {
        $student = $data['student'] === null ? null : (Student::query()->where('ulid', $data['student'])->first()
            ?? throw ValidationException::withMessages(['student' => __('This student cannot be found.')]));
        $nope = fn (): never => throw ValidationException::withMessages(['to' => __('You cannot write to this person.')]);
        $membership = $this->access->membership($by);

        [$parent, $staff, $office] = match (true) {
            // A parent writes to the office or to a teacher of their child.
            $data['to'] === 'office' && $this->isParent($by) => [$by->id, null, true],
            $data['to'] === 'teacher' && $this->isParent($by) => (function () use ($by, $data, $nope): array {
                $teacher = Membership::query()->where('ulid', (string) $data['id'])->first() ?? $nope();
                array_key_exists($teacher->id, $this->teachersOf($by)) || $nope();

                return [$by->id, $teacher->id, false];
            })(),
            // Staff write to one parent (office: anyone; a teacher: parents of students they teach).
            $data['to'] === 'parent' && ($this->isOffice($by) || $this->isTeacher($by)) => (function () use ($by, $data, $nope, $membership): array {
                $guardian = Guardian::query()->where('ulid', (string) $data['id'])->whereNotNull('user_id')->first() ?? $nope();

                if ($this->isOffice($by)) {
                    return [(int) $guardian->user_id, null, true];
                }

                $this->taughtStudents($by)->whereIn('student_id', StudentGuardian::query()->where('guardian_id', $guardian->id)->select('student_id'))
                    ->exists() || $nope();

                return [(int) $guardian->user_id, $membership?->id, false];
            })(),
            default => $nope(),
        };

        // The child, when named, must be the parent's own.
        if ($student !== null && ! in_array($student->id, $this->childrenOf(User::query()->findOrFail($parent)), true)) {
            throw ValidationException::withMessages(['student' => __('This is not a child of this parent.')]);
        }

        return DB::transaction(function () use ($by, $data, $parent, $staff, $office, $student): Conversation {
            $conversation = Conversation::query()->create(['subject' => $data['subject'], 'parent_user_id' => $parent, 'staff_membership_id' => $staff,
                'to_office' => $office, 'student_id' => $student?->id, 'started_by' => $by->id, 'last_message_at' => now()]);
            $this->add($conversation, $by, $data['body']);
            $this->activity->record('conversation.started', ['type' => 'conversation', 'id' => $conversation->ulid, 'label' => $conversation->subject]);

            return $conversation;
        });
    }

    public function reply(Conversation $conversation, User $by, string $body): ConversationMessage
    {
        $this->canReply($conversation, $by) || abort(403);

        return DB::transaction(fn (): ConversationMessage => $this->add($conversation, $by, $body));
    }

    public function canRead(Conversation $conversation, User $user): bool
    {
        return $this->canReply($conversation, $user) || $conversation->parent_user_id === $user->id
            || ($conversation->to_office && $this->isOffice($user))
            || ($conversation->staff_membership_id !== null && $conversation->staff_membership_id === $this->access->membership($user)?->id)
            || $this->access->can($user, 'messages.view_all');
    }

    /** The parent and the school side may write. Teacher conversations close when the school turns them off. */
    public function canReply(Conversation $conversation, User $user): bool
    {
        if (! $conversation->to_office && ! $this->teachersOn()) {
            return false;
        }

        return $conversation->parent_user_id === $user->id
            || ($conversation->to_office && $this->isOffice($user))
            || (! $conversation->to_office && $conversation->staff_membership_id === $this->access->membership($user)?->id);
    }

    public function markRead(Conversation $conversation, User $user): void
    {
        $last = (int) ConversationMessage::query()->where('conversation_id', $conversation->id)->max('id');
        ConversationRead::query()->updateOrCreate(['conversation_id' => $conversation->id, 'user_id' => $user->id], ['last_read_message_id' => $last]);
    }

    /**
     * Conversations this person takes part in (as parent, office or teacher); with "all", every one
     * (leadership).
     *
     * @return Builder<Conversation>
     */
    public function visible(User $user, bool $all): Builder
    {
        if ($all && $this->access->can($user, 'messages.view_all')) {
            return Conversation::query();
        }

        $membership = $this->access->membership($user)?->id;
        $office = $this->isOffice($user);

        return Conversation::query()->where(fn (Builder $q) => $q->where('parent_user_id', $user->id)
            ->when($office, fn (Builder $o) => $o->orWhere('to_office', true))
            ->when($membership !== null, fn (Builder $t) => $t->orWhere('staff_membership_id', $membership)));
    }

    /** Sends staff alerts that waited for office hours; returns how many people were told. */
    public function sendDueAlerts(): int
    {
        $told = 0;
        $due = ConversationMessage::query()->whereNull('alerted_at')->whereNotNull('alert_due_at')->where('alert_due_at', '<=', now())
            ->orderBy('id')->limit(500)->get();

        foreach ($due->groupBy('conversation_id') as $messages) {
            DB::transaction(function () use ($messages, &$told): void {
                $ids = ConversationMessage::query()->whereIn('id', $messages->pluck('id'))->whereNull('alerted_at')->lockForUpdate()->pluck('id');

                if ($ids->isEmpty()) {
                    return;
                }

                ConversationMessage::query()->whereIn('id', $ids)->update(['alerted_at' => now()]);
                $last = $messages->whereIn('id', $ids)->sortByDesc('id')->first() ?? throw new \LogicException('No message.');
                $conversation = Conversation::query()->findOrFail($last->conversation_id);
                $told += $this->tellStaff($conversation, User::query()->findOrFail($last->user_id));
            });
        }

        return $told;
    }

    private function add(Conversation $conversation, User $by, string $body): ConversationMessage
    {
        $now = CarbonImmutable::now();
        $fromParent = $by->id === $conversation->parent_user_id;
        // Staff alerts wait for office hours (D131); parents are told at once.
        $due = $fromParent ? $this->hours->nextOpening($now) : null;
        $message = ConversationMessage::query()->create(['conversation_id' => $conversation->id, 'user_id' => $by->id, 'body' => $body,
            'alert_due_at' => $due, 'alerted_at' => $fromParent && $due !== null && $due->greaterThan($now) ? null : $now]);
        $conversation->update(['last_message_at' => $now]);
        $this->markRead($conversation, $by);

        if (! $fromParent) {
            $this->notifier->send(self::TO_PARENT, [$conversation->parent_user_id], $this->alert($conversation, $by));
        } elseif ($message->alerted_at !== null) {
            $this->tellStaff($conversation, $by);
        }

        return $message;
    }

    private function tellStaff(Conversation $conversation, User $author): int
    {
        $staff = $conversation->to_office
            ? $this->access->holders('messages.office')
            : Membership::query()->whereKey($conversation->staff_membership_id)->pluck('user_id')->map(intval(...))->all();

        return $this->notifier->send(self::TO_STAFF, array_values(array_diff($staff, [$author->id])), $this->alert($conversation, $author));
    }

    private function alert(Conversation $conversation, User $author): Message
    {
        return Message::lang('messages.notify.title', 'messages.notify.body', ['name' => $author->name, 'subject' => $conversation->subject],
            '/messages/'.$conversation->ulid);
    }
}
