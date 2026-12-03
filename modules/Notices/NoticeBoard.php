<?php

declare(strict_types=1);

namespace Modules\Notices;

use App\Access\Access;
use App\Activity\ActivityLog;
use App\Files\PrivateFiles;
use App\Models\User;
use App\Notify\Message;
use App\Notify\Notifier;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Academic\Models\SchoolClass;
use Modules\Academic\Models\Section;
use Modules\Academic\Models\TeacherAssignment;
use Modules\Notices\Models\Notice;
use Modules\Notices\Models\NoticeGroup;
use Modules\Notices\Models\NoticeRecipient;
use Modules\Notices\Models\NoticeTarget;
use Modules\Students\Enrollments;
use Modules\Students\Models\Enrollment;
use Modules\Students\Models\Guardian;
use Modules\Students\Models\StudentGuardian;

/**
 * Sending notices and their read receipts (D126–D129). The office sends to anyone; a teacher
 * sends only to the sections they teach (their parents and students, or one parent of a child
 * there). Notices go out at once, with no approval. "Send again" reaches the people who have not
 * read it yet, at most once an hour.
 */
final class NoticeBoard
{
    public const REMIND_EVERY_MINUTES = 60;

    public const TYPES = ['parent' => 'notices.parent', 'student' => 'notices.student', 'staff' => 'notices.staff'];

    private const CHUNK = 500;

    public function __construct(
        private readonly Access $access,
        private readonly Audience $audience,
        private readonly Notifier $notifier,
        private readonly PrivateFiles $files,
        private readonly ActivityLog $activity,
    ) {}

    public function sendsToAll(User $user): bool
    {
        return $this->access->can($user, 'notices.send_all');
    }

    /**
     * Sections a teacher may send to: the ones they are class teacher of or teach.
     *
     * @return list<int>
     */
    public function ownSections(User $user): array
    {
        $membership = $this->access->membership($user);

        if ($membership === null) {
            return [];
        }

        return array_values(array_unique(array_map(intval(...), [
            ...Section::query()->where('class_teacher_id', $membership->id)->pluck('id')->all(),
            ...TeacherAssignment::query()->where('membership_id', $membership->id)->pluck('section_id')->all(),
        ])));
    }

    /**
     * @param  array{title: string, body: string, to_parents: bool, to_students: bool, to_staff: bool, targets: list<array{kind: string, id: string|null}>}  $data
     */
    public function send(User $user, array $data, ?UploadedFile $file): Notice
    {
        $targets = $this->targets($user, $data['targets']);
        $toStaff = $data['to_staff'] && $this->sendsToAll($user);
        $people = $this->audience->resolve(array_map(fn (array $t): array => ['kind' => $t['kind'], 'id' => $t['id']], $targets),
            $data['to_parents'], $data['to_students'], $toStaff);
        unset($people[$user->id]);

        if ($people === []) {
            throw ValidationException::withMessages(['targets' => __('Nobody would get this notice. Choose other people.')]);
        }

        return DB::transaction(function () use ($user, $data, $file, $targets, $toStaff, $people): Notice {
            $stored = $file === null ? null : $this->files->storeDocument($file, 'notice', $user, 'file');
            $notice = Notice::query()->create(['title' => $data['title'], 'body' => $data['body'], 'to_parents' => $data['to_parents'],
                'to_students' => $data['to_students'], 'to_staff' => $toStaff, 'stored_file_id' => $stored?->id,
                'sent_by' => $this->access->membership($user)?->id, 'sent_at' => now(), 'recipients' => count($people)]);

            foreach ($targets as $target) {
                NoticeTarget::query()->create(['notice_id' => $notice->id, 'kind' => $target['kind'], 'target_id' => $target['id'], 'label' => $target['label']]);
            }

            $now = now()->format('Y-m-d H:i:s');
            $rows = [];

            foreach ($people as $person => $as) {
                $rows[] = ['school_id' => $notice->school_id, 'notice_id' => $notice->id, 'user_id' => $person, 'as' => $as, 'created_at' => $now, 'updated_at' => $now];
            }

            foreach (array_chunk($rows, self::CHUNK) as $part) {
                NoticeRecipient::query()->insert($part);
            }

            $this->tell($notice, $people);
            $this->activity->record('notice.sent', ['type' => 'notice', 'id' => $notice->ulid, 'label' => $notice->title],
                ['recipients' => ['new' => count($people)]]);

            return $notice;
        });
    }

    /** Tells the people who have not read it yet, again. */
    public function remind(Notice $notice): int
    {
        if ($notice->reminded_at !== null && $notice->reminded_at->gt(now()->subMinutes(self::REMIND_EVERY_MINUTES))) {
            throw ValidationException::withMessages(['notice' => __('It was sent again less than an hour ago. Try later.')]);
        }

        $unread = NoticeRecipient::query()->where('notice_id', $notice->id)->whereNull('read_at')->pluck('as', 'user_id')
            ->mapWithKeys(fn ($as, $user): array => [(int) $user => (string) $as])->all();

        if ($unread === []) {
            throw ValidationException::withMessages(['notice' => __('Everybody has read it.')]);
        }

        $notice->update(['reminded_at' => now()]);
        $this->tell($notice, $unread);
        $this->activity->record('notice.reminded', ['type' => 'notice', 'id' => $notice->ulid, 'label' => $notice->title],
            ['unread' => ['new' => count($unread)]]);

        return count($unread);
    }

    /** Marks it read for this person (when they open it). Returns false when they are not a recipient. */
    public function read(Notice $notice, User $user): bool
    {
        $row = NoticeRecipient::query()->where('notice_id', $notice->id)->where('user_id', $user->id)->first();

        if ($row === null) {
            return false;
        }

        if ($row->read_at === null) {
            $row->update(['read_at' => now()]);
        }

        return true;
    }

    /** The sender, people who see every notice, and its recipients may open it. */
    public function canOpen(Notice $notice, User $user): bool
    {
        return $this->isSender($notice, $user) || $this->access->can($user, 'notices.view_all')
            || NoticeRecipient::query()->where('notice_id', $notice->id)->where('user_id', $user->id)->exists();
    }

    /** The sender and people who see every notice see who read it and may send it again. */
    public function canManage(Notice $notice, User $user): bool
    {
        return $this->isSender($notice, $user) || $this->access->can($user, 'notices.view_all');
    }

    private function isSender(Notice $notice, User $user): bool
    {
        return $notice->sent_by !== null && $notice->sent_by === $this->access->membership($user)?->id;
    }

    /**
     * @param  array<int, string>  $people  user id => parent|student|staff
     */
    private function tell(Notice $notice, array $people): void
    {
        $message = new Message($notice->title, Str::limit(trim(preg_replace('/\s+/', ' ', $notice->body) ?? ''), 297), '/notices/'.$notice->ulid);
        $byKind = [];

        foreach ($people as $person => $as) {
            $byKind[$as][] = $person;
        }

        foreach ($byKind as $as => $users) {
            $this->notifier->send(self::TYPES[$as], $users, $message);
        }
    }

    /**
     * Checks the targets the person chose and names them as they are now.
     *
     * @param  list<array{kind: string, id: string|null}>  $raw
     * @return list<array{kind: string, id: int|null, label: string}>
     */
    private function targets(User $user, array $raw): array
    {
        $all = $this->sendsToAll($user);
        $own = $all ? [] : $this->ownSections($user);
        $out = [];
        $refuse = fn (): never => throw ValidationException::withMessages(['targets' => __('You may only send notices to the classes you teach.')]);
        $unknown = fn (): never => throw ValidationException::withMessages(['targets' => __('One of the chosen people or classes no longer exists.')]);

        foreach ($raw as $target) {
            $kind = $target['kind'];
            $id = $target['id'];

            $out[] = match ($kind) {
                'school' => $all ? ['kind' => 'school', 'id' => null, 'label' => (string) __('Whole school')] : $refuse(),
                'staff' => $all ? ['kind' => 'staff', 'id' => null, 'label' => (string) __('All staff')] : $refuse(),
                'class' => (function () use ($all, $id, $refuse, $unknown): array {
                    $all || $refuse();
                    $class = SchoolClass::query()->where('ulid', $id)->first() ?? $unknown();

                    return ['kind' => 'class', 'id' => $class->id, 'label' => $class->name];
                })(),
                'section' => (function () use ($all, $own, $id, $refuse, $unknown): array {
                    $section = Section::query()->with('schoolClass')->where('ulid', $id)->first() ?? $unknown();
                    $all || in_array($section->id, $own, true) || $refuse();

                    return ['kind' => 'section', 'id' => $section->id, 'label' => trim(($section->schoolClass->name ?? '').' '.$section->name)];
                })(),
                'group' => (function () use ($all, $id, $refuse, $unknown): array {
                    $all || $refuse();
                    $group = NoticeGroup::query()->where('ulid', $id)->first() ?? $unknown();

                    return ['kind' => 'group', 'id' => $group->id, 'label' => $group->name];
                })(),
                'parent' => (function () use ($all, $own, $id, $refuse, $unknown): array {
                    $guardian = Guardian::query()->where('ulid', $id)->whereNotNull('user_id')->first() ?? $unknown();
                    $all || $this->teachesAChildOf($guardian, $own) || $refuse();

                    return ['kind' => 'parent', 'id' => (int) $guardian->user_id, 'label' => trim($guardian->first_name.' '.$guardian->last_name)];
                })(),
                default => throw ValidationException::withMessages(['targets' => __('Choose who gets the notice.')]),
            };
        }

        return $out;
    }

    /**
     * @param  list<int>  $sections
     */
    private function teachesAChildOf(Guardian $guardian, array $sections): bool
    {
        $year = Enrollments::currentYear();

        return $year !== null && $sections !== [] && Enrollment::query()->where('academic_year_id', $year->id)->whereIn('section_id', $sections)
            ->whereNull('ends_on')->whereIn('student_id', StudentGuardian::query()->where('guardian_id', $guardian->id)->select('student_id'))->exists();
    }
}
