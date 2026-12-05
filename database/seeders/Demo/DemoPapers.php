<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use App\Models\User;
use Illuminate\Support\Collection;
use Modules\Certificates\Issuer;
use Modules\Certificates\Models\CertificateTemplate;
use Modules\Certificates\Templates;
use Modules\Students\Enrollments;
use Modules\Students\Models\Enrollment;
use Modules\Students\Models\Student;

/**
 * A few certificates and letters already given, so the "Given" list is not empty in the demo:
 * participation certificates and study letters for current students, leaving letters for
 * students who left. Only papers whose text is true today (no last-year awards that would
 * print this year's class).
 */
final class DemoPapers
{
    public function __construct(
        private readonly Templates $templates,
        private readonly Issuer $issuer,
    ) {}

    public function fill(User $owner): int
    {
        $templates = $this->templates->all()->keyBy('built_in');
        $year = Enrollments::currentYear();

        if ($year === null) {
            return 0;
        }

        // The first two students (by name) of the first three sections.
        $sections = Enrollment::query()->where('academic_year_id', $year->id)->whereNull('ends_on')
            ->orderBy('section_id')->distinct()->limit(3)->pluck('section_id');
        $current = Student::query()->where('status', 'active')
            ->whereIn('id', Enrollment::query()->where('academic_year_id', $year->id)->whereNull('ends_on')->whereIn('section_id', $sections)->select('student_id'))
            ->orderBy('last_name')->orderBy('first_name')->orderBy('id')->limit(6)->get();
        $left = Student::query()->whereIn('status', ['alumni', 'left'])->orderBy('id')->limit(2)->get();

        $count = 0;
        $give = function (?CertificateTemplate $template, Collection $students) use ($owner, &$count): void {
            if ($template !== null && $students->isNotEmpty()) {
                $count += count($this->issuer->issue($owner, $template, $students->values()));
            }
        };
        $give($templates->get('participation'), $current->take(4));
        $give($templates->get('study'), $current->slice(4));
        $give($templates->get('leaving'), $left);

        return $count;
    }
}
