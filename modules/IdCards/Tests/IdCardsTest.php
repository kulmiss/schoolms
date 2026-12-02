<?php

declare(strict_types=1);

namespace Modules\IdCards\Tests;

use App\Access\Access;
use App\Access\DefaultRoles;
use App\Features\Features;
use App\Features\SwitchScope;
use App\Models\ActivityEntry;
use App\Models\Plan;
use App\Models\Role;
use App\Models\School;
use App\Models\User;
use App\Pdf\PdfRenderer;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Attendance\Models\AttendanceCard;
use Modules\IdCards\IdCards;
use Modules\Students\Models\Student;
use Tests\TestCase;

final class IdCardsTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private User $owner;

    private string $section;

    /** @var array<string, string> first name => id */
    private array $students = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-10-20 10:00:00', 'Africa/Nairobi'));
        $this->school = $this->makeSchool(['timezone' => 'Africa/Nairobi', 'name' => 'Sunrise School', 'date_format' => 'DD/MM/YYYY',
            'plan_id' => Plan::query()->where('key', 'pro')->value('id')]);
        $this->owner = $this->withRole($this->school, DefaultRoles::OWNER);
        $this->actingAs($this->owner)->fromApp();

        $this->postJson('/api/v1/academic/years', ['name' => '2026/2027', 'starts_on' => '2026-09-01', 'ends_on' => '2027-07-31'])->assertCreated();
        $class = $this->postJson('/api/v1/academic/classes', ['name' => 'Grade 4', 'level' => 'primary'])->assertCreated()->json();
        $this->section = (string) $class['sections'][0]['id'];
        $this->putJson("/api/v1/academic/sections/$this->section", ['name' => 'A'])->assertOk();

        foreach (['Brian' => 'male', 'Amina' => 'female'] as $name => $gender) {
            $this->students[$name] = (string) $this->postJson('/api/v1/students', [
                'first_name' => $name, 'last_name' => 'Otieno', 'gender' => $gender, 'date_of_birth' => '2016-03-02',
                'admitted_on' => '2026-09-01', 'section' => $this->section,
            ])->assertCreated()->json('id');
        }
    }

    /**
     * A PDF maker that keeps the pages it was given (the real one is tested in tests/Unit/Pdf).
     *
     * @return object{pages: list<string>, paper: string, landscape: bool, sheets: string|null}
     */
    private function fakePdf(): object
    {
        $fake = new class implements PdfRenderer
        {
            /** @var list<string> */
            public array $pages = [];

            public string $paper = '';

            public bool $landscape = false;

            public ?string $sheets = null;

            public function render(array $pages, string $paper = 'A4', string $title = '', bool $landscape = false): string
            {
                [$this->pages, $this->paper, $this->landscape] = [$pages, $paper, $landscape];

                return '%PDF-cards';
            }

            public function sheets(string $pdf, string $paper = 'A4', bool $twoSided = false, string $title = ''): string
            {
                $this->sheets = $paper.($twoSided ? ' two-sided' : '');

                return '%PDF-sheets';
            }
        };
        $this->app->instance(PdfRenderer::class, $fake);

        return $fake;
    }

    private function number(string $name): string
    {
        return (string) $this->inSchool($this->school, fn () => Student::query()->where('ulid', $this->students[$name])->value('student_no'));
    }

    public function test_setup_and_settings(): void
    {
        $this->getJson('/api/v1/idcards/setup')->assertOk()
            ->assertJsonPath('settings', ['template' => 'classic', 'valid_until' => null, 'back_text' => null, 'contact' => null])
            ->assertJsonPath('default_valid_until', '2027-07-31')
            ->assertJsonPath('sections', [['id' => $this->section, 'label' => 'Grade 4 A']])
            ->assertJsonPath('staff', true);

        $this->putJson('/api/v1/idcards/settings', ['template' => 'vertical', 'valid_until' => '2027-08-31', 'back_text' => '  Return me  ', 'contact' => ' '])
            ->assertOk()->assertExactJson(['template' => 'vertical', 'valid_until' => '2027-08-31', 'back_text' => 'Return me', 'contact' => null]);
        $this->putJson('/api/v1/idcards/settings', ['template' => 'fancy'])->assertJsonValidationErrors('template');
        $this->putJson('/api/v1/idcards/settings', ['valid_until' => '31/08/2027'])->assertJsonValidationErrors('valid_until');

        $this->assertSame(['Amina Otieno', 'Brian Otieno'], array_column($this->getJson('/api/v1/idcards/students?section='.$this->section)->json('data'), 'name'));
    }

    public function test_cards_have_a_front_and_a_back_with_the_attendance_qr(): void
    {
        $fake = $this->fakePdf();
        $this->get('/api/v1/idcards/pdf?'.http_build_query(['section' => $this->section, 'layout' => 'card']))->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')->assertHeader('Content-Disposition', 'inline; filename="id-cards-grade-4-a.pdf"');

        $this->assertSame(['CR80', true, null], [$fake->paper, $fake->landscape, $fake->sheets]);
        $this->assertCount(4, $fake->pages);
        [$front, $back] = [$fake->pages[0], $fake->pages[1]];
        $this->assertStringContainsString('Amina Otieno', $front);
        $this->assertStringContainsString($this->number('Amina'), $front);
        $this->assertStringContainsString('Grade 4 A', $front);
        $this->assertStringContainsString('STUDENT', $front);
        $this->assertStringContainsString('AO', $front);
        $this->assertStringContainsString('Valid until 31/07/2027', $back);
        $this->assertStringContainsString('If you find it, please return it to the school office.', $back);

        // The QR is the attendance card code (the Phase 3 scanner reads it).
        $code = $this->inSchool($this->school, fn () => AttendanceCard::query()->where('holder_type', 'student')
            ->where('holder_id', Student::query()->where('ulid', $this->students['Amina'])->value('id'))->value('code'));
        $this->assertIsString($code);
        $this->assertStringContainsString(IdCards::qr(AttendanceCard::PREFIX.$code), $back);
        $this->inSchool($this->school, fn () => $this->assertSame(1, ActivityEntry::query()->where('action', 'idcards.printed')->count()));
    }

    public function test_without_qr_attendance_the_qr_holds_the_student_number(): void
    {
        app(Features::class)->set(SwitchScope::School, $this->school->id, 'attendance.qr', false);
        $fake = $this->fakePdf();
        $this->get('/api/v1/idcards/pdf?'.http_build_query(['section' => $this->section, 'layout' => 'card', 'only' => $this->students['Brian']]))->assertOk();

        $this->assertCount(2, $fake->pages);
        $this->assertStringContainsString(IdCards::qr($this->number('Brian')), $fake->pages[1]);
        $this->inSchool($this->school, fn () => $this->assertSame(0, AttendanceCard::query()->count()));
    }

    public function test_upright_cards_and_sheets_to_cut_out(): void
    {
        $this->putJson('/api/v1/idcards/settings', ['template' => 'vertical'])->assertOk();
        $fake = $this->fakePdf();
        $this->get('/api/v1/idcards/pdf?'.http_build_query(['section' => $this->section, 'layout' => 'A4']))->assertOk()
            ->assertSeeText('%PDF-sheets');
        $this->assertSame(['CR80', false, 'A4 two-sided'], [$fake->paper, $fake->landscape, $fake->sheets]);

        $this->getJson('/api/v1/idcards/pdf?'.http_build_query(['section' => $this->section, 'layout' => 'A3']))->assertJsonValidationErrors('layout');
        $this->getJson('/api/v1/idcards/pdf?'.http_build_query(['section' => $this->section, 'layout' => 'card', 'only' => '01JUNKNOWN0000000000000000']))
            ->assertJsonValidationErrors('only');
    }

    public function test_texts_are_escaped(): void
    {
        $this->putJson('/api/v1/idcards/settings', ['back_text' => '<script>x</script>', 'contact' => '<b>Call</b>'])->assertOk();
        $fake = $this->fakePdf();
        $this->get('/api/v1/idcards/pdf?'.http_build_query(['section' => $this->section, 'layout' => 'card']))->assertOk();

        $this->assertStringContainsString('&lt;script&gt;x&lt;/script&gt;', $fake->pages[1]);
        $this->assertStringContainsString('&lt;b&gt;Call&lt;/b&gt;', $fake->pages[1]);
        $this->assertStringNotContainsString('<script>', $fake->pages[1]);
    }

    public function test_staff_cards(): void
    {
        $teacher = $this->withRole($this->school, DefaultRoles::TEACHER);
        $staff = $this->getJson('/api/v1/idcards/staff')->assertOk()->json('data');
        $this->assertContains($teacher->name, array_column($staff, 'name'));

        $fake = $this->fakePdf();
        $id = collect($staff)->firstWhere('name', $teacher->name)['id'];
        $this->get('/api/v1/idcards/pdf?'.http_build_query(['staff' => 1, 'only' => $id, 'layout' => 'card']))->assertOk()
            ->assertHeader('Content-Disposition', 'inline; filename="staff-id-cards.pdf"');
        $this->assertCount(2, $fake->pages);
        $this->assertStringContainsString('STAFF', $fake->pages[0]);
        $this->assertStringContainsString(e($teacher->name), $fake->pages[0]);
    }

    public function test_rights_and_schools_stay_apart(): void
    {
        $registrar = $this->withRole($this->school, DefaultRoles::REGISTRAR);
        $this->actingAs($registrar)->getJson('/api/v1/idcards/setup')->assertOk()->assertJsonPath('staff', true);

        // Without the right to see staff there are no staff cards.
        $this->inSchool($this->school, function (): void {
            $role = Role::query()->where('key', DefaultRoles::REGISTRAR)->firstOrFail();
            $role->update(['permissions' => array_values(array_diff($role->permissions ?? [], ['staff.view']))]);
        });
        app(Access::class)->flush();
        $this->actingAs($registrar)->getJson('/api/v1/idcards/setup')->assertOk()->assertJsonPath('staff', false);
        $this->actingAs($registrar)->getJson('/api/v1/idcards/staff')->assertForbidden();
        $this->actingAs($registrar)->getJson('/api/v1/idcards/pdf?staff=1&layout=card')->assertForbidden();

        $teacher = $this->withRole($this->school, DefaultRoles::TEACHER);
        $this->actingAs($teacher)->getJson('/api/v1/idcards/setup')->assertForbidden();

        $stranger = $this->withRole($this->makeSchool(), DefaultRoles::OWNER);
        $this->actingAs($stranger)->getJson('/api/v1/idcards/students?section='.$this->section)->assertNotFound();
        $this->actingAs($stranger)->getJson('/api/v1/idcards/pdf?'.http_build_query(['section' => $this->section, 'layout' => 'card']))->assertNotFound();
    }
}
