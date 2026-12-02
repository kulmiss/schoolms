<?php

declare(strict_types=1);

namespace Modules\IdCards;

use App\Activity\ActivityLog;
use App\Features\Features;
use App\Files\PrivateFiles;
use App\Models\School;
use App\Models\StoredFile;
use App\Pdf\PdfRenderer;
use App\Schools\SchoolBrand;
use App\Schools\SchoolDates;
use App\Settings\SchoolSettings;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Collection;
use Modules\Academic\Models\AcademicYear;
use Modules\Academic\Models\Section;
use Modules\Attendance\Cards as AttendanceCards;
use Modules\Attendance\Models\AttendanceCard;
use Modules\Staff\Models\StaffProfile;
use Modules\Students\Models\Enrollment;
use Modules\Students\Models\Student;

/**
 * ID cards (brief: several templates, school colours, front + back, QR). The QR is the
 * attendance card code when the school scans QR cards for attendance (so the Phase 3 scanner
 * reads it); otherwise it is the student or staff number.
 */
final class IdCards
{
    public const TEMPLATES = ['classic', 'vertical', 'minimal'];

    public const MAX_AT_ONCE = 200;

    public function __construct(
        private readonly SchoolSettings $settings,
        private readonly SchoolBrand $brand,
        private readonly PrivateFiles $files,
        private readonly Features $features,
        private readonly ActivityLog $activity,
        private readonly PdfRenderer $pdf,
    ) {}

    /**
     * A section's current students, in name order.
     *
     * @return Collection<int, Student>
     */
    public function studentsOf(Section $section): Collection
    {
        $year = AcademicYear::query()->where('is_current', true)->first();

        if ($year === null) {
            return new Collection;
        }

        $ids = Enrollment::query()->where('section_id', $section->id)->where('academic_year_id', $year->id)->whereNull('ends_on')->select('student_id');

        return Student::query()->whereIn('id', $ids)->where('status', 'active')->orderBy('last_name')->orderBy('first_name')->orderBy('id')->get();
    }

    /**
     * The card PDF: on a card printer (front, back, front, back…) or on sheets to cut out.
     *
     * @param  Collection<int, Student>|Collection<int, StaffProfile>  $holders
     * @param  'card'|'A4'|'Letter'  $layout
     */
    public function pdf(School $school, Collection $holders, string $layout, ?Section $section = null): string
    {
        $template = (string) $this->settings->get('idcards.template');
        $template = in_array($template, self::TEMPLATES, true) ? $template : 'classic';
        $year = AcademicYear::query()->where('is_current', true)->first();
        $validUntil = $this->settings->get('idcards.valid_until');
        $validUntil = is_string($validUntil) ? $validUntil : $year?->ends_on->toDateString();
        $common = [
            'template' => $template,
            'school' => ['name' => $school->name, 'color' => $this->brand->color($school), 'logo' => $this->brand->logoDataUri($school)],
            'year' => $year->name ?? '',
            'validUntil' => $validUntil === null ? null : SchoolDates::day($school, $validUntil),
            'backText' => $this->settings->get('idcards.back_text') ?? __('This card belongs to the school. If you find it, please return it to the school office.'),
            'contact' => $this->settings->get('idcards.contact'),
        ];
        $pages = [];

        foreach ($this->cards($school, $holders, $section) as $card) {
            foreach (['front', 'back'] as $side) {
                $pages[] = view('idcards::card', $common + ['card' => $card, 'side' => $side])->render();
            }
        }

        $title = $section === null ? (string) __('Staff ID cards') : (string) __('ID cards :section', ['section' => $section->label()]);
        $cards = $this->pdf->render($pages, 'CR80', $title, $template !== 'vertical');
        $this->activity->record('idcards.printed', ['type' => $section === null ? 'staff' : 'section', 'id' => $section?->ulid,
            'label' => $section === null ? (string) __('Staff') : $section->label()], ['count' => ['new' => $holders->count()]]);

        return $layout === 'card' ? $cards : $this->pdf->sheets($cards, $layout, true, $title);
    }

    /**
     * What goes on each card.
     *
     * @param  Collection<int, Student>|Collection<int, StaffProfile>  $holders
     * @return list<array{kind: string, name: string, number: string, line: string, photo: string|null, initials: string, qr: string}>
     */
    private function cards(School $school, Collection $holders, ?Section $section): array
    {
        $type = $holders->first() instanceof Student ? 'student' : 'staff';
        // Attendance cards belong to the student, or to the staff member's place in the school.
        $key = fn (Student|StaffProfile $h): int => $h instanceof Student ? $h->id : $h->membership_id;
        $codes = $this->attendanceCodes($school, $type, array_values(array_map($key, $holders->all())));
        $cards = [];

        foreach ($holders as $holder) {
            if ($holder instanceof Student) {
                $name = $holder->fullName();
                $number = $holder->student_no;
                $line = $section?->label() ?? '';
                $photo = $this->photo($holder->photo_file_id);
            } else {
                $name = (string) ($holder->membership->user->name ?? '');
                $number = $holder->staff_no;
                $line = (string) $holder->job_title;
                $photo = null;
            }

            $code = $codes[$key($holder)] ?? null;
            $cards[] = ['kind' => $type, 'name' => $name, 'number' => $number, 'line' => $line, 'photo' => $photo,
                'initials' => self::initials($name), 'qr' => self::qr($code === null ? $number : AttendanceCard::PREFIX.$code)];
        }

        return $cards;
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, string> holder id => code (empty when the school has no Attendance module)
     */
    private function attendanceCodes(School $school, string $type, array $ids): array
    {
        if ($ids === [] || ! class_exists(AttendanceCards::class) || ! $this->features->enabled('attendance.qr', $school)) {
            return [];
        }

        return app(AttendanceCards::class)->codesFor($type, $ids)->all();
    }

    private function photo(?int $fileId): ?string
    {
        $file = $fileId === null ? null : StoredFile::query()->find($fileId);
        $bytes = $file === null ? null : $this->files->contents($file);

        return $file === null || $bytes === null ? null : 'data:'.$file->mime.';base64,'.base64_encode($bytes);
    }

    /** The QR as an SVG picture, with the quiet border scanners need. */
    public static function qr(string $text): string
    {
        $svg = (new Writer(new ImageRenderer(new RendererStyle(240, 2), new SvgImageBackEnd)))->writeString($text);

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }

    public static function initials(string $name): string
    {
        $parts = preg_split('/\s+/u', trim($name)) ?: [];
        $first = $parts[0] ?? '';
        $last = count($parts) > 1 ? (string) end($parts) : '';

        return mb_strtoupper(mb_substr($first, 0, 1).mb_substr($last, 0, 1));
    }
}
