<?php

declare(strict_types=1);

namespace Modules\Certificates;

use App\Access\Access;
use App\Activity\ActivityLog;
use App\Models\School;
use App\Models\User;
use App\Pdf\PdfRenderer;
use App\Schools\SchoolBrand;
use App\Schools\SchoolDates;
use App\Support\Sequences;
use App\Tenancy\CurrentSchool;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Certificates\Models\CertificateIssue;
use Modules\Certificates\Models\CertificateTemplate;
use Modules\Students\Models\Student;

/**
 * Gives certificates and letters to students: each gets its own number (CERT-2027-0001,
 * LET-2027-0001) and the text is stored exactly as printed, so a reprint is the same paper.
 */
final class Issuer
{
    public const MAX_AT_ONCE = 200;

    private const PREFIX = ['certificate' => 'CERT', 'letter' => 'LET'];

    public function __construct(
        private readonly Access $access,
        private readonly ActivityLog $activity,
        private readonly Sequences $sequences,
        private readonly CurrentSchool $context,
        private readonly PdfRenderer $pdf,
        private readonly SchoolBrand $brand,
    ) {}

    /** Today in the school's own time zone. */
    public function today(): string
    {
        return Carbon::now($this->school()->timezone)->toDateString();
    }

    /**
     * @param  Collection<int, Student>  $students
     * @return list<CertificateIssue>
     */
    public function issue(User $user, CertificateTemplate $template, Collection $students): array
    {
        if ($students->isEmpty() || $students->count() > self::MAX_AT_ONCE) {
            throw ValidationException::withMessages(['students' => __('Choose 1 to :max students.', ['max' => self::MAX_AT_ONCE])]);
        }

        $school = $this->school();
        $issuedOn = $this->today();
        $by = $this->access->membership($user)?->id;
        $year = substr($issuedOn, 0, 4);
        $prefix = self::PREFIX[$template->kind];

        return DB::transaction(function () use ($template, $students, $school, $issuedOn, $by, $year, $prefix): array {
            $issued = [];

            foreach ($students as $student) {
                $number = sprintf('%s-%s-%04d', $prefix, $year, $this->sequences->next("certificate:$prefix:$year"));
                $values = Placeholders::values($school, $student, $issuedOn, $number);
                $issued[] = CertificateIssue::query()->create([
                    'template_id' => $template->id, 'student_id' => $student->id, 'number' => $number, 'kind' => $template->kind,
                    'title' => Placeholders::fill($template->title, $values), 'body' => Placeholders::fill($template->body, $values),
                    'signers' => $template->signers, 'paper' => $template->paper, 'issued_on' => $issuedOn, 'issued_by' => $by,
                ]);
            }

            $this->activity->record('certificate.issued', ['type' => 'certificate_template', 'id' => $template->ulid, 'label' => $template->name],
                ['count' => ['new' => count($issued)], 'numbers' => ['new' => $issued[0]->number.(count($issued) > 1 ? ' … '.end($issued)->number : '')]]);

            return $issued;
        }, Sequences::RETRIES);
    }

    /** A paper that is never saved (preview): number PREVIEW, dated today. */
    public function sample(CertificateTemplate $template, Student $student): CertificateIssue
    {
        $today = $this->today();
        $values = Placeholders::values($this->school(), $student, $today, (string) __('PREVIEW'));
        $sample = new CertificateIssue([
            'number' => __('PREVIEW'), 'kind' => $template->kind, 'paper' => $template->paper, 'issued_on' => $today, 'signers' => $template->signers,
            'title' => Placeholders::fill($template->title, $values), 'body' => Placeholders::fill($template->body, $values),
        ]);

        return $sample->setRelation('student', $student);
    }

    /** Withdraws a paper given by mistake. It stays in the list (and its number is never reused). */
    public function revoke(User $user, CertificateIssue $issue, string $reason): void
    {
        if ($issue->revoked_at !== null) {
            throw ValidationException::withMessages(['reason' => __('This paper was already withdrawn.')]);
        }

        $issue->update(['revoked_at' => now(), 'revoked_reason' => $reason, 'revoked_by' => $this->access->membership($user)?->id]);
        $this->activity->record('certificate.revoked', ['type' => 'certificate', 'id' => $issue->ulid, 'label' => $issue->number],
            ['reason' => ['new' => $reason]]);
    }

    /**
     * One PDF for papers of the same kind and size (a sheet each).
     *
     * @param  Collection<int, CertificateIssue>  $issues
     */
    public function pdf(Collection $issues): string
    {
        $school = $this->school();
        $first = $issues->first() ?? throw ValidationException::withMessages(['issues' => __('Nothing to print.')]);
        $brand = ['name' => $school->name, 'color' => $this->brand->color($school), 'logo' => $this->brand->logoDataUri($school)];
        $pages = [];

        foreach ($issues as $issue) {
            $data = ['issue' => $issue, 'student' => $issue->student?->fullName() ?? '', 'school' => $brand,
                'date' => SchoolDates::day($school, $issue->issued_on->toDateString())];
            $pages[] = ($issue->kind === 'certificate' ? view('certificates::certificate', $data) : view('certificates::letter', $data))->render();
        }

        return $this->pdf->render($pages, $first->paper === 'Letter' ? 'Letter' : 'A4', $first->title, $first->kind === 'certificate');
    }

    private function school(): School
    {
        return School::query()->findOrFail($this->context->idOrFail());
    }
}
