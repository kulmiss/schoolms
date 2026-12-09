<?php

declare(strict_types=1);

namespace Modules\Certificates\Tests;

use App\Access\DefaultRoles;
use App\Models\School;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Certificates\Models\CertificateIssue;
use Modules\Certificates\Models\CertificateTemplate;
use Tests\TestCase;

final class CertificatesTest extends TestCase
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
        $this->school = $this->makeSchool(['timezone' => 'Africa/Nairobi', 'name' => 'Sunrise School', 'date_format' => 'DD/MM/YYYY']);
        $this->owner = $this->withRole($this->school, DefaultRoles::OWNER);
        $this->actingAs($this->owner)->fromApp();

        $this->postJson('/api/v1/academic/years', ['name' => '2026/2027', 'starts_on' => '2026-09-01', 'ends_on' => '2027-07-31'])->assertCreated();
        $class = $this->postJson('/api/v1/academic/classes', ['name' => 'Grade 4', 'level' => 'primary'])->assertCreated()->json();
        $this->section = (string) $class['sections'][0]['id'];
        $this->putJson("/api/v1/academic/sections/$this->section", ['name' => 'A'])->assertOk();

        foreach (['Amina' => 'female', 'Brian' => 'male'] as $name => $gender) {
            $this->students[$name] = (string) $this->postJson('/api/v1/students', [
                'first_name' => $name, 'last_name' => 'Otieno', 'gender' => $gender, 'date_of_birth' => '2016-03-02',
                'admitted_on' => '2026-09-01', 'section' => $this->section,
            ])->assertCreated()->json('id');
        }
    }

    private function template(string $builtIn): string
    {
        return (string) $this->inSchool($this->school, fn () => CertificateTemplate::query()->where('built_in', $builtIn)->value('ulid'));
    }

    /**
     * @param  list<string>  $students
     * @return list<array<string, mixed>>
     */
    private function issue(string $template, array $students): array
    {
        return $this->postJson('/api/v1/certificates', ['template' => $template, 'students' => $students])->assertCreated()->json('data');
    }

    public function test_the_ready_templates_are_made_once_and_stay_deleted(): void
    {
        $templates = $this->getJson('/api/v1/certificates/templates')->assertOk();
        $this->assertSame(['Certificate of achievement', 'Certificate of participation', 'Leaving letter', 'Study letter'],
            array_column($templates->json('data'), 'name'));
        $this->assertContains('student_name', $templates->json('placeholders'));
        $templates->assertJsonPath('sections', [['id' => $this->section, 'label' => 'Grade 4 A']]);
        $this->assertCount(4, $this->getJson('/api/v1/certificates/templates')->json('data'));

        $this->deleteJson('/api/v1/certificates/templates/'.$this->template('participation'))->assertNoContent();
        $this->assertCount(3, $this->getJson('/api/v1/certificates/templates')->json('data'));
    }

    public function test_templates_only_accept_known_placeholders(): void
    {
        $this->getJson('/api/v1/certificates/templates')->assertOk();
        $body = ['kind' => 'letter', 'name' => 'Fees letter', 'title' => 'Letter for {studnet_name}', 'body' => '{student_name} {class} {oops}',
            'signers' => ['Principal', 'Accountant'], 'paper' => 'Letter'];
        $this->postJson('/api/v1/certificates/templates', $body)
            ->assertJsonPath('errors.body.0', 'Unknown placeholder: {studnet_name}, {oops}. Use the buttons to add one.');

        $created = $this->postJson('/api/v1/certificates/templates', ['title' => 'Letter for {student_name}', 'body' => "Line one\r\nLine two"] + $body)
            ->assertCreated()->assertJsonPath('paper', 'Letter')->assertJsonPath('body', "Line one\nLine two")->assertJsonPath('built_in', false);
        $this->putJson('/api/v1/certificates/templates/'.$created->json('id'), ['kind' => 'certificate'] + $body)->assertJsonValidationErrors('kind');
        $this->putJson('/api/v1/certificates/templates/'.$created->json('id'), ['signers' => ['a', 'b', 'c', 'd']] + $body)->assertJsonValidationErrors('signers');
        $this->putJson('/api/v1/certificates/templates/'.$created->json('id'), array_diff_key(['title' => 'Hi', 'body' => 'Hi', 'signers' => ['', ' Head ']] + $body, ['kind' => 1]))
            ->assertOk()->assertJsonPath('signers', ['Head']);
    }

    public function test_papers_get_their_own_numbers_and_the_text_as_printed(): void
    {
        $this->getJson('/api/v1/certificates/templates')->assertOk();
        $letters = $this->issue($this->template('study'), [$this->students['Brian'], $this->students['Amina']]);
        $this->assertSame(['LET-2026-0001', 'LET-2026-0002'], array_column($letters, 'number'));
        $this->assertSame(['Brian Otieno', 'Amina Otieno'], array_column(array_column($letters, 'student'), 'name'));
        $this->assertSame('CERT-2026-0001', $this->issue($this->template('achievement'), [$this->students['Amina']])[0]['number']);
        $this->assertSame('LET-2026-0003', $this->issue($this->template('study'), [$this->students['Amina']])[0]['number']);

        $amina = $this->inSchool($this->school, fn () => CertificateIssue::query()->where('number', 'LET-2026-0002')->firstOrFail());
        $this->assertSame("This is to confirm that Amina Otieno (student number {$this->number('Amina')}), born on 02/03/2016, is a student of Sunrise School. "
            ."She is in Grade 4 A in the 2026/2027 school year.\n\nThis letter is given at the request of her family.", $amina->body);
        $this->assertStringContainsString('He is in Grade 4 A', (string) $this->inSchool($this->school,
            fn () => CertificateIssue::query()->where('number', 'LET-2026-0001')->value('body')));

        // Changing the template later does not change a paper already given.
        $template = $this->getJson('/api/v1/certificates/templates')->json('data.3');
        $this->putJson('/api/v1/certificates/templates/'.$template['id'], ['body' => 'New text'] + array_intersect_key($template, array_flip(['name', 'title', 'signers', 'paper'])))->assertOk();
        $this->assertSame($amina->body, $this->inSchool($this->school, fn () => $amina->refresh()->body));

        $list = $this->getJson('/api/v1/certificates?q=Amina')->assertOk();
        $this->assertSame(['LET-2026-0003', 'CERT-2026-0001', 'LET-2026-0002'], array_column($list->json('data'), 'number'));
        $this->assertSame(['LET-2026-0002'], array_column($this->getJson('/api/v1/certificates?q=0002&kind=letter')->json('data'), 'number'));
        $this->postJson('/api/v1/certificates', ['template' => $this->template('study'), 'students' => []])->assertJsonValidationErrors('students');
    }

    private function number(string $name): string
    {
        return (string) $this->getJson('/api/v1/students/'.$this->students[$name])->json('student_no');
    }

    public function test_the_pdf_is_sideways_for_certificates_and_one_kind_at_a_time(): void
    {
        $this->getJson('/api/v1/certificates/templates')->assertOk();
        $cert = $this->issue($this->template('achievement'), [$this->students['Amina'], $this->students['Brian']]);
        $letter = $this->issue($this->template('study'), [$this->students['Amina']]);

        $pdf = $this->get('/api/v1/certificates/pdf?issues='.implode(',', array_column($cert, 'id')))->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')->assertHeader('Content-Disposition', 'inline; filename="certificate-of-achievement.pdf"');
        $content = (string) $pdf->getContent();
        $this->assertStringStartsWith('%PDF', $content);
        $this->assertSame(['landscape'], $this->shapes($content));
        $this->assertSame(2, preg_match_all('#/Type /Page[^s]#', $content));

        $letterPdf = (string) $this->get('/api/v1/certificates/pdf?issues='.$letter[0]['id'])->assertOk()
            ->assertHeader('Content-Disposition', 'inline; filename="let-2026-0001.pdf"')->getContent();
        $this->assertSame(['portrait'], $this->shapes($letterPdf));
        $this->assertSame(1, preg_match_all('#/Type /Page[^s]#', $letterPdf));

        $this->getJson('/api/v1/certificates/pdf?issues='.$cert[0]['id'].','.$letter[0]['id'])->assertJsonValidationErrors('issues');
        $this->getJson('/api/v1/certificates/pdf?issues=01JUNKNOWN0000000000000000')->assertNotFound();
    }

    /**
     * @return list<string> the shapes of all page boxes in a PDF
     */
    private function shapes(string $pdf): array
    {
        preg_match_all('#/MediaBox \[0 0 ([\d.]+) ([\d.]+)\]#', $pdf, $boxes, PREG_SET_ORDER);

        return array_values(array_unique(array_map(fn (array $b): string => (float) $b[1] > (float) $b[2] ? 'landscape' : 'portrait', $boxes)));
    }

    public function test_texts_are_escaped_and_withdrawn_papers_say_so(): void
    {
        $this->getJson('/api/v1/certificates/templates')->assertOk();
        $template = $this->postJson('/api/v1/certificates/templates', ['kind' => 'letter', 'name' => 'Odd', 'title' => '<i>Hi</i>',
            'body' => '<script>alert(1)</script> {student_name}', 'signers' => ['<b>Head</b>'], 'paper' => 'A4'])->assertCreated()->json('id');
        $issued = $this->issue((string) $template, [$this->students['Amina']])[0];

        $html = $this->inSchool($this->school, fn () => view('certificates::letter', [
            'issue' => CertificateIssue::query()->where('ulid', $issued['id'])->firstOrFail(), 'student' => 'Amina',
            'school' => ['name' => 'A & B', 'color' => '#123456', 'logo' => null], 'date' => '20/10/2026'])->render());
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt; Amina Otieno', $html);
        $this->assertStringContainsString('&lt;i&gt;Hi&lt;/i&gt;', $html);
        $this->assertStringContainsString('&lt;b&gt;Head&lt;/b&gt;', $html);
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('WITHDRAWN', $html);

        $this->postJson("/api/v1/certificates/{$issued['id']}/revoke", ['reason' => ''])->assertJsonValidationErrors('reason');
        $this->postJson("/api/v1/certificates/{$issued['id']}/revoke", ['reason' => 'Wrong name'])->assertOk()
            ->assertJsonPath('revoked.reason', 'Wrong name');
        $this->postJson("/api/v1/certificates/{$issued['id']}/revoke", ['reason' => 'Again'])->assertJsonValidationErrors('reason');
        $html = $this->inSchool($this->school, fn () => view('certificates::letter', [
            'issue' => CertificateIssue::query()->where('ulid', $issued['id'])->firstOrFail(), 'student' => 'Amina',
            'school' => ['name' => 'A', 'color' => '#123456', 'logo' => null], 'date' => '20/10/2026'])->render());
        $this->assertStringContainsString('WITHDRAWN', $html);
        $this->assertSame(1, $this->getJson('/api/v1/certificates')->json('meta.total'));
    }

    public function test_a_preview_saves_nothing_and_uses_no_number(): void
    {
        $this->getJson('/api/v1/certificates/templates')->assertOk();
        $this->get('/api/v1/certificates/preview?'.http_build_query(['template' => $this->template('leaving'), 'student' => $this->students['Amina']]))
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->inSchool($this->school, fn () => $this->assertSame(0, CertificateIssue::query()->count()));
        $this->assertSame('LET-2026-0001', $this->issue($this->template('leaving'), [$this->students['Amina']])[0]['number']);
    }

    public function test_students_are_found_by_section_or_name_including_former_students(): void
    {
        $this->postJson("/api/v1/students/{$this->students['Brian']}/leave", ['status' => 'alumni', 'left_on' => '2026-10-01', 'reason' => 'Moved'])->assertOk();
        $this->assertSame(['Amina Otieno'], array_column($this->getJson('/api/v1/certificates/students?section='.$this->section)->json('data'), 'name'));
        $this->assertSame([['name' => 'Brian Otieno', 'status' => 'left']], array_map(fn (array $s): array => ['name' => $s['name'], 'status' => $s['status']],
            $this->getJson('/api/v1/certificates/students?q=bri')->json('data')));
        $this->assertSame([], $this->getJson('/api/v1/certificates/students?q=b')->json('data'));

        // A leaving letter for a former student shows the leaving date.
        $this->getJson('/api/v1/certificates/templates')->assertOk();
        $letter = $this->issue($this->template('leaving'), [$this->students['Brian']])[0];
        $this->assertStringContainsString('from 01/09/2026 to 01/10/2026. His last class was Grade 4 A.', (string) $this->inSchool($this->school,
            fn () => CertificateIssue::query()->where('ulid', $letter['id'])->value('body')));
    }

    public function test_rights_and_schools_stay_apart(): void
    {
        $this->getJson('/api/v1/certificates/templates')->assertOk();
        $issued = $this->issue($this->template('study'), [$this->students['Amina']])[0];

        $teacher = $this->withRole($this->school, DefaultRoles::TEACHER);
        $this->actingAs($teacher)->getJson('/api/v1/certificates')->assertForbidden();

        $registrar = $this->withRole($this->school, DefaultRoles::REGISTRAR);
        $this->actingAs($registrar)->getJson('/api/v1/certificates')->assertOk()->assertJsonPath('meta.total', 1);
        $this->actingAs($registrar)->postJson('/api/v1/certificates', ['template' => $this->template('study'), 'students' => [$this->students['Brian']]])
            ->assertCreated();
        $this->actingAs($registrar)->postJson('/api/v1/certificates/templates', ['kind' => 'letter', 'name' => 'x', 'title' => 'x', 'body' => 'x',
            'signers' => [], 'paper' => 'A4'])->assertForbidden();

        $other = $this->makeSchool();
        $stranger = $this->withRole($other, DefaultRoles::OWNER);
        $this->actingAs($stranger)->postJson("/api/v1/certificates/{$issued['id']}/revoke", ['reason' => 'x'])->assertNotFound();
        $this->actingAs($stranger)->get('/api/v1/certificates/pdf?issues='.$issued['id'])->assertNotFound();
        $this->actingAs($stranger)->getJson('/api/v1/certificates/templates')->assertOk()->assertJsonCount(4, 'data');
        $this->actingAs($stranger)->postJson('/api/v1/certificates', ['template' => $this->template('study'), 'students' => [$this->students['Amina']]])
            ->assertJsonValidationErrors('template');
    }
}
