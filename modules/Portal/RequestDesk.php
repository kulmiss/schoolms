<?php

declare(strict_types=1);

namespace Modules\Portal;

use App\Access\Access;
use App\Activity\ActivityLog;
use App\Features\Features;
use App\Models\School;
use App\Models\User;
use App\Notify\Message;
use App\Notify\Notifier;
use App\Schools\SchoolDates;
use App\Tenancy\CurrentSchool;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Certificates\Issuer;
use Modules\Certificates\Models\CertificateIssue;
use Modules\Certificates\Models\CertificateTemplate;
use Modules\Certificates\Templates;
use Modules\Portal\Models\ParentRequest;
use Modules\Students\Families;
use Modules\Students\Models\Student;

/**
 * Parent requests (D134, D136). A parent asks for an absence/leave (up to 30 days, from two weeks
 * back to three months ahead) or a letter. The office (portal.requests) approves or refuses with
 * a note; attendance is not changed by itself. An approved letter is issued in Certificates (it
 * needs certificates.issue too) and the parent downloads it.
 */
final class RequestDesk
{
    public const NEW = 'portal.request_new';

    public const DECIDED = 'portal.request_decided';

    public const MAX_DAYS = 30;

    public const DAYS_BACK = 14;

    public const DAYS_AHEAD = 90;

    public function __construct(
        private readonly Families $families,
        private readonly Access $access,
        private readonly Features $features,
        private readonly CurrentSchool $context,
        private readonly Notifier $notifier,
        private readonly ActivityLog $activity,
        private readonly Issuer $issuer,
        private readonly Templates $templates,
    ) {}

    public function lettersOn(): bool
    {
        return $this->features->enabled('certificates', $this->school());
    }

    /**
     * Letter types parents can ask for (the school's letter templates; the ready ones are made on first use).
     *
     * @return Collection<int, CertificateTemplate>
     */
    public function letterTypes(): Collection
    {
        return $this->lettersOn() ? $this->templates->all()->where('kind', 'letter')->values() : collect();
    }

    /**
     * @param  array{student: string, kind: string, from: string|null, to: string|null, reason: string, template: string|null}  $data
     */
    public function ask(User $parent, array $data): ParentRequest
    {
        $student = Student::query()->where('ulid', $data['student'])->first();
        $student !== null && $this->families->isParentOf($parent->id, $student->id)
            || throw ValidationException::withMessages(['student' => __('Choose one of your children.')]);
        $fields = $data['kind'] === 'absence' ? $this->absence($data) : $this->letter($data);

        return DB::transaction(function () use ($parent, $student, $data, $fields): ParentRequest {
            $request = ParentRequest::query()->create(['kind' => $data['kind'], 'student_id' => $student->id, 'parent_user_id' => $parent->id,
                'reason' => $data['reason'], 'status' => 'waiting'] + $fields);
            $this->notifier->send(self::NEW, $this->access->holders('portal.requests'), Message::lang('portal.notify.new_title',
                "portal.notify.new_{$request->kind}", ['parent' => $parent->name, 'name' => trim($student->first_name.' '.$student->last_name)],
                '/portal/requests'));

            return $request;
        });
    }

    public function decide(User $by, ParentRequest $request, bool $approve, ?string $note): ParentRequest
    {
        if ($request->status !== 'waiting') {
            throw ValidationException::withMessages(['request' => __('This request was already answered.')]);
        }

        if ($approve && $request->kind === 'letter' && (! $this->lettersOn() || ! $this->access->can($by, 'certificates.issue'))) {
            abort(403, __('Issuing letters needs the right to issue certificates.'));
        }

        return DB::transaction(function () use ($by, $request, $approve, $note): ParentRequest {
            // Locked: two office people cannot answer the same request at once.
            $fresh = ParentRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();
            $fresh->status === 'waiting' || throw ValidationException::withMessages(['request' => __('This request was already answered.')]);
            $student = Student::query()->withTrashed()->findOrFail($fresh->student_id);
            $issue = null;

            if ($approve && $fresh->kind === 'letter') {
                $template = CertificateTemplate::query()->find($fresh->template_id)
                    ?? throw ValidationException::withMessages(['request' => __('This letter type no longer exists.')]);
                $issue = $this->issuer->issue($by, $template, collect([$student]))[0];
            }

            $fresh->update(['status' => $approve ? 'approved' : 'refused', 'decided_by' => $this->access->membership($by)?->id, 'decided_at' => now(),
                'decision_note' => $note, 'certificate_issue_id' => $issue?->id]);
            $this->activity->record($approve ? 'parent_request.approved' : 'parent_request.refused',
                ['type' => 'student', 'id' => $student->ulid, 'label' => $student->activityLabel()], ['kind' => ['new' => $fresh->kind]]);
            $this->notifier->send(self::DECIDED, [$fresh->parent_user_id], Message::lang('portal.notify.decided_title',
                $approve ? 'portal.notify.approved' : 'portal.notify.refused', ['name' => trim($student->first_name.' '.$student->last_name)], '/portal'));

            return $fresh;
        });
    }

    /** The letter of an approved request, unless the school took it back. */
    public function issuedLetter(ParentRequest $request): ?CertificateIssue
    {
        $issue = $request->certificate_issue_id === null ? null : CertificateIssue::query()->find($request->certificate_issue_id);

        return $issue !== null && $issue->revoked_at === null ? $issue : null;
    }

    public function pdf(CertificateIssue $issue): string
    {
        return $this->issuer->pdf(collect([$issue]));
    }

    public function day(string $iso): string
    {
        return SchoolDates::day($this->school(), $iso);
    }

    /**
     * @param  array{from: string|null, to: string|null}  $data
     * @return array{from_on: string, to_on: string}
     */
    private function absence(array $data): array
    {
        $from = $data['from'] ?? throw ValidationException::withMessages(['from' => __('Choose the first day.')]);
        $to = $data['to'] ?? $from;
        $today = CarbonImmutable::now($this->school()->timezone)->startOfDay();
        $first = CarbonImmutable::parse($from);
        $last = CarbonImmutable::parse($to);

        if ($last->lt($first)) {
            throw ValidationException::withMessages(['to' => __('The last day cannot be before the first day.')]);
        }

        if ($first->lt($today->subDays(self::DAYS_BACK)) || $last->gt($today->addDays(self::DAYS_AHEAD))) {
            throw ValidationException::withMessages(['from' => __('Choose days from two weeks ago to three months ahead.')]);
        }

        if ($first->diffInDays($last) + 1 > self::MAX_DAYS) {
            throw ValidationException::withMessages(['to' => __('At most :days days in one request.', ['days' => self::MAX_DAYS])]);
        }

        return ['from_on' => $first->toDateString(), 'to_on' => $last->toDateString()];
    }

    /**
     * @param  array{template: string|null}  $data
     * @return array{template_id: int}
     */
    private function letter(array $data): array
    {
        $template = $this->letterTypes()->firstWhere('ulid', (string) $data['template']);

        return ['template_id' => $template->id ?? throw ValidationException::withMessages(['template' => __('Choose a letter type.')])];
    }

    private function school(): School
    {
        return School::query()->findOrFail($this->context->idOrFail());
    }
}
