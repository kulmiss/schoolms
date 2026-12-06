<?php

declare(strict_types=1);

namespace Modules\Imports\Tests;

use App\Access\DefaultRoles;
use App\Features\Features;
use App\Features\SwitchScope;
use App\Invitations\InvitationNotification;
use App\Models\ActivityEntry;
use App\Models\Invitation;
use App\Models\Plan;
use App\Models\School;
use App\Models\User;
use DateTimeImmutable;
use DateTimeInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Modules\Imports\Models\ImportBatch;
use Modules\Students\Models\Enrollment;
use Modules\Students\Models\Guardian;
use Modules\Students\Models\Student;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Tests\TestCase;

final class ImportTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->school = $this->makeSchool(['code' => 'HS', 'date_format' => 'DD/MM/YYYY']);
        $this->owner = $this->withRole($this->school, DefaultRoles::OWNER);
        $this->actingAs($this->owner)->fromApp();

        $this->postJson('/api/v1/academic/years', ['name' => '2026/2027', 'starts_on' => '2026-09-01', 'ends_on' => '2027-07-31'])->assertCreated();
        $class = $this->postJson('/api/v1/academic/classes', ['name' => 'Grade 1', 'level' => 'primary'])->assertCreated()->json();
        $this->putJson('/api/v1/academic/sections/'.$class['sections'][0]['id'], ['name' => 'A', 'capacity' => 3])->assertOk();
        $this->postJson('/api/v1/academic/classes/'.$class['id'].'/sections', ['name' => 'B'])->assertCreated();
        $this->postJson('/api/v1/academic/classes', ['name' => 'Grade 2', 'level' => 'primary'])->assertCreated();
    }

    /**
     * @param  list<list<string>>  $lines
     */
    private function csv(array $lines, string $separator = ','): UploadedFile
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'csv');
        $handle = fopen($path, 'w');
        $this->assertNotFalse($handle);

        foreach ($lines as $line) {
            fputcsv($handle, $line, $separator, '"', '');
        }

        fclose($handle);

        return new UploadedFile($path, 'students.csv', null, null, true);
    }

    /**
     * @param  list<list<mixed>>  $lines
     */
    private function xlsx(array $lines): UploadedFile
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'xls').'.xlsx';
        $writer = new XlsxWriter;
        $writer->openToFile($path);

        // Date cells get a date format, as Excel saves them.
        $dateStyle = (new Style)->setFormat('yyyy-mm-dd');

        foreach ($lines as $line) {
            $writer->addRow(new Row(array_map(fn (mixed $v): Cell => $v instanceof DateTimeInterface
                ? Cell::fromValue($v, $dateStyle)
                : Cell::fromValue($v), $line)));
        }

        $writer->close();

        return new UploadedFile($path, 'students.xlsx', null, null, true);
    }

    /**
     * @return array<string, mixed>
     */
    private function upload(string $type, UploadedFile $file): array
    {
        return $this->post("/api/v1/imports/$type", ['file' => $file], ['Accept' => 'application/json'])->assertCreated()->json();
    }

    public function test_people_see_only_what_they_may_import(): void
    {
        // Always in the same order. Old fee balances: the owner only (Fees module, D108).
        $this->assertSame(['students', 'guardians', 'staff', 'opening_balances'], array_column($this->getJson('/api/v1/imports')->assertOk()->json('data'), 'key'));

        $registrar = $this->withRole($this->school, DefaultRoles::REGISTRAR);
        $this->assertEqualsCanonicalizing(['students', 'guardians', 'staff'], array_column($this->switchTo($registrar)->fromApp()->getJson('/api/v1/imports')->json('data'), 'key'));

        $teacher = $this->withRole($this->school, DefaultRoles::TEACHER);
        $this->switchTo($teacher)->fromApp()->getJson('/api/v1/imports')->assertForbidden();
        $this->post('/api/v1/imports/students', ['file' => $this->csv([['first_name']])], ['Accept' => 'application/json'])->assertForbidden();

        // The school owner switches the module off: it is gone.
        app(Features::class)->set(SwitchScope::SchoolPreference, $this->school->id, 'imports', false);
        $this->switchTo($this->owner)->fromApp()->getJson('/api/v1/imports')->assertForbidden();
    }

    public function test_templates_have_the_header_row_and_a_help_sheet(): void
    {
        $csv = $this->get('/api/v1/imports/students/template?format=csv')->assertOk();
        // Starts with a byte-order mark, so Excel opens it as UTF-8.
        $content = (string) file_get_contents($csv->getFile()->getPathname());
        $this->assertStringStartsWith("\u{FEFF}", $content);
        $header = str_getcsv(trim(substr($content, 3)), ',', '"', '');
        $this->assertSame('first_name', $header[0]);
        $this->assertContains('guardian2_phone', $header);

        $xlsx = $this->get('/api/v1/imports/students/template')->assertOk();
        $reader = new XlsxReader;
        $reader->open($xlsx->getFile()->getPathname());
        $sheets = [];

        foreach ($reader->getSheetIterator() as $sheet) {
            $rows = [];

            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $row->toArray();
            }

            $sheets[$sheet->getName()] = $rows;
        }

        $reader->close();
        $this->assertSame(['Data', 'Help'], array_keys($sheets));
        $this->assertCount(1, $sheets['Data'], 'Only the header: nothing is imported by mistake.');
        $this->assertSame('first_name', $sheets['Help'][1][0]);
    }

    public function test_students_preview_shows_errors_duplicates_and_runs_only_good_rows(): void
    {
        // Already in the school: Omar with his mother's phone.
        $omar = $this->postJson('/api/v1/students', ['first_name' => 'Omar', 'last_name' => 'Yusuf', 'admitted_on' => '2026-09-01', 'date_of_birth' => '2018-01-05'])->json('id');
        $this->postJson("/api/v1/students/$omar/guardians", ['first_name' => 'Fatuma', 'last_name' => 'Ali', 'phone' => '+251911000001', 'relation' => 'mother'])->assertCreated();

        $preview = $this->upload('students', $this->csv([
            ['First name', 'last_name', 'gender', 'date_of_birth', 'class', 'section', 'guardian_name', 'guardian_relation', 'guardian_phone', 'notes'],
            ['Amina', 'Yusuf', 'F', '10/03/2019', 'Grade 1', 'A', 'Fatuma Ali', 'Mother', '+251 911 000 001', 'x'],
            ['Liya', '', 'F', '31/02/2019', 'Grade 9', '', '', '', '', ''],
            ['Omar', 'Yusuf', 'M', '05/01/2018', '', '', 'Fatuma Ali', 'mother', '+251911000001', ''],
            ['Daniel', 'Otieno', 'boy', '2019-07-01', 'Grade 1', '', 'Peter', '', '', ''],
            ['Grace', 'Mwangi', 'girl', '', 'Grade 1', 'A', '', '', '', ''],
            ['Grace', 'Mwangi', 'girl', '', 'Grade 1', 'A', '', '', '', ''],
        ]));

        $this->assertSame(['notes'], $preview['ignored_columns']);
        $this->assertSame(['rows' => 6, 'ready' => 2, 'errors' => 2, 'duplicates' => 2], $preview['totals']);
        $rows = $preview['rows'];
        $this->assertSame(2, $rows[0]['line']);
        $this->assertStringContainsString('Fatuma Ali', $rows[0]['notes'][0]);
        $this->assertSame(['last_name', 'date_of_birth', 'class'], array_keys($rows[1]['errors']));
        $this->assertStringContainsString('HS-', (string) $rows[2]['duplicate']);
        $this->assertSame(['section', 'guardian_name'], array_keys($rows[3]['errors']));
        $this->assertNull($rows[4]['duplicate']);
        $this->assertNotNull($rows[5]['duplicate'], 'The same student twice in one file.');

        // Another person never sees this batch (it holds personal data).
        $registrar = $this->withRole($this->school, DefaultRoles::REGISTRAR);
        $this->switchTo($registrar)->fromApp()->postJson("/api/v1/import-batches/{$preview['id']}/run")->assertNotFound();

        $result = $this->switchTo($this->owner)->fromApp()->postJson("/api/v1/import-batches/{$preview['id']}/run")->assertOk()->json();
        $this->assertSame(['imported' => 2, 'skipped_errors' => 2, 'skipped_duplicates' => 2], array_intersect_key($result, array_flip(['imported', 'skipped_errors', 'skipped_duplicates'])));
        $this->assertSame([2, 6], array_column($result['results'], 'line'));

        $this->inSchool($this->school, function () use ($omar): void {
            $amina = Student::query()->where('first_name', 'Amina')->firstOrFail();
            $this->assertSame('2019-03-10', $amina->date_of_birth?->toDateString());
            $this->assertSame('female', $amina->gender);
            $this->assertSame(1, Enrollment::query()->where('student_id', $amina->id)->count());
            // Siblings share the mother: she is linked, not added twice.
            $this->assertSame(1, Guardian::query()->where('phone', '+251911000001')->count());
            $this->assertSame(2, Guardian::query()->where('phone', '+251911000001')->firstOrFail()->studentLinks()->count());
            $this->assertSame(2, Student::query()->where('last_name', 'Yusuf')->count());
            $this->assertNotNull($omar);
            $this->assertSame(1, ActivityEntry::query()->where('action', 'import.completed')->count());
            $this->assertSame(0, ImportBatch::query()->count(), 'The rows are deleted after the import.');
        });
    }

    public function test_duplicates_can_be_added_on_purpose_and_sections_never_overflow(): void
    {
        $preview = $this->upload('students', $this->csv([
            ['first_name', 'last_name', 'class', 'section'],
            ['A', 'One', 'Grade 1', 'A'],
            ['B', 'Two', 'Grade 1', 'A'],
            ['C', 'Three', 'Grade 1', 'A'],
            ['D', 'Four', 'Grade 1', 'A'],
            ['A', 'One', 'Grade 1', 'B'],
        ]));
        $this->assertSame('section', array_key_first($preview['rows'][3]['errors']), 'Section A holds 3.');

        $result = $this->postJson("/api/v1/import-batches/{$preview['id']}/run", ['include_duplicates' => true])->assertOk()->json();
        $this->assertSame(4, $result['imported']);
        $this->assertSame(4, $this->inSchool($this->school, fn () => Student::query()->count()));
    }

    public function test_excel_files_semicolons_and_ethiopian_dates_are_read(): void
    {
        // Excel: a real date cell and a phone typed as a number.
        $preview = $this->upload('students', $this->xlsx([
            ['first_name', 'last_name', 'date_of_birth', 'guardian_name', 'guardian_phone'],
            ['Amina', 'Yusuf', new DateTimeImmutable('2019-03-10'), 'Fatuma Ali', 251911000009],
            ['Omar', 'Yusuf', 43534, 'Fatuma Ali', 251911000009],
        ]));
        $this->assertSame([], $preview['rows'][0]['errors']);
        $this->assertSame('2019-03-10', $preview['rows'][0]['values']['date_of_birth']);
        $this->assertSame('251911000009', $preview['rows'][0]['values']['guardian_phone']);
        // A date Excel keeps as a day number (43534 = 10 March 2019).
        $this->assertSame([], $preview['rows'][1]['errors']);

        $preview = $this->upload('students', $this->csv([['first_name', 'last_name', 'date_of_birth'], ['Liya', 'Bekele', '01/01/2012']], ';'));
        $this->assertSame([], $preview['rows'][0]['errors']);

        // An Ethiopian school writes dates in E.C.: 01/01/2019 E.C. is 11 September 2026.
        $this->school->forceFill(['calendar' => 'ethiopian'])->save();
        $preview = $this->upload('students', $this->csv([['first_name', 'last_name', 'admitted_on'], ['Abel', 'Tesfaye', '01/01/2019'], ['Hana', 'Girma', '06/13/2015']]));
        $this->postJson("/api/v1/import-batches/{$preview['id']}/run")->assertOk();
        $this->assertSame('2026-09-11', $this->inSchool($this->school, fn () => Student::query()->where('first_name', 'Abel')->firstOrFail()->admitted_on->toDateString()));
        // Pagume 6, 2015 E.C. (a leap year) is 11 September 2023.
        $this->assertSame('2023-09-11', $this->inSchool($this->school, fn () => Student::query()->where('first_name', 'Hana')->firstOrFail()->admitted_on->toDateString()));
    }

    public function test_bad_files_are_refused_with_a_clear_message(): void
    {
        $this->post('/api/v1/imports/students', ['file' => $this->csv([['first_name', 'gender'], ['A', 'F']])], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonValidationErrors('file');
        $this->post('/api/v1/imports/students', ['file' => $this->csv([['first_name', 'last_name']])], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonValidationErrors('file');
        $this->post('/api/v1/imports/students', ['file' => $this->csv([['first_name', 'last_name', 'first_name'], ['a', 'b', 'c']])], ['Accept' => 'application/json'])
            ->assertStatus(422);
        $this->post('/api/v1/imports/students', ['file' => UploadedFile::fake()->createWithContent('x.pdf', '%PDF-1.4')], ['Accept' => 'application/json'])
            ->assertStatus(422);

        $lines = [['first_name', 'last_name']];

        for ($i = 0; $i <= 2000; $i++) {
            $lines[] = ['A'.$i, 'B'];
        }

        $this->post('/api/v1/imports/students', ['file' => $this->csv($lines)], ['Accept' => 'application/json'])->assertStatus(422)->assertJsonValidationErrors('file');
    }

    public function test_the_plan_limit_stops_the_whole_import(): void
    {
        $free = Plan::query()->where('key', 'free')->firstOrFail();
        $free->forceFill(['max_students' => 2])->save();
        $this->school->forceFill(['plan_id' => $free->id])->save();

        $preview = $this->upload('students', $this->csv([['first_name', 'last_name'], ['A', 'One'], ['B', 'Two'], ['C', 'Three']]));
        $this->assertNotNull($preview['problem']);
        $this->postJson("/api/v1/import-batches/{$preview['id']}/run")->assertStatus(422);
        $this->assertSame(0, $this->inSchool($this->school, fn () => Student::query()->count()), 'All or nothing.');
    }

    public function test_parents_are_linked_to_students_by_number(): void
    {
        $amina = $this->postJson('/api/v1/students', ['first_name' => 'Amina', 'last_name' => 'Yusuf', 'admitted_on' => '2026-09-01'])->json('student_no');
        $this->postJson('/api/v1/students', ['first_name' => 'Omar', 'last_name' => 'Yusuf', 'admitted_on' => '2026-09-01'])->assertCreated();
        $omar = $this->inSchool($this->school, fn () => Student::query()->where('first_name', 'Omar')->value('student_no'));

        $preview = $this->upload('guardians', $this->csv([
            ['student_no', 'guardian_name', 'guardian_relation', 'guardian_phone'],
            [$amina, 'Fatuma Ali', 'mother', '+251911000001'],
            [$omar, 'Fatuma Ali', 'mother', '+251911000001'],
            ['NOPE-1', 'Fatuma Ali', 'mother', ''],
        ]));
        $this->assertSame('student_no', array_key_first($preview['rows'][2]['errors']));

        $this->postJson("/api/v1/import-batches/{$preview['id']}/run")->assertOk()->assertJsonPath('imported', 2);
        $this->assertSame(1, $this->inSchool($this->school, fn () => Guardian::query()->count()));

        // The same file again: both are now duplicates.
        $again = $this->upload('guardians', $this->csv([['student_no', 'guardian_name', 'guardian_phone'], [$amina, 'Fatuma Ali', '+251911000001']]));
        $this->assertNotNull($again['rows'][0]['duplicate']);
    }

    public function test_staff_lists_become_invitations_with_codes(): void
    {
        Notification::fake();
        $this->withRole($this->school, DefaultRoles::TEACHER, User::factory()->create(['email' => 'taken@example.com']));

        $preview = $this->upload('staff', $this->csv([
            ['name', 'email', 'phone', 'role'],
            ['Tigist Haile', 'tigist@example.com', '', 'Teacher'],
            ['Abebe Kebede', '', '+251 911 222 333', 'accountant'],
            ['Taken Person', 'TAKEN@example.com', '', 'teacher'],
            ['No Contact', '', '', 'teacher'],
            ['Bad Phone', '', '0911222333', 'teacher'],
            ['Big Boss', 'boss@example.com', '', 'owner'],
        ]));
        $this->assertNotNull($preview['rows'][2]['duplicate']);
        $this->assertSame('email', array_key_first($preview['rows'][3]['errors']));
        $this->assertSame('phone', array_key_first($preview['rows'][4]['errors']));
        $this->assertSame('role', array_key_first($preview['rows'][5]['errors']));

        $result = $this->postJson("/api/v1/import-batches/{$preview['id']}/run")->assertOk()->json();
        $this->assertSame(2, $result['imported']);
        $this->assertMatchesRegularExpression('/^\S{6,}$/', (string) $result['results'][0]['code']);
        $this->assertSame(2, $this->inSchool($this->school, fn () => Invitation::query()->count()));
        Notification::assertSentOnDemand(InvitationNotification::class, fn ($n, $channels, $notifiable) => $notifiable->routes['mail'] === 'tigist@example.com');

        // A registrar may not invite people with more rights than they have.
        $registrar = $this->withRole($this->school, DefaultRoles::REGISTRAR);
        $preview = $this->switchTo($registrar)->fromApp()->post('/api/v1/imports/staff', ['file' => $this->csv([['name', 'email', 'role'], ['P', 'p@example.com', 'principal']])], ['Accept' => 'application/json'])->json();
        $this->assertSame('role', array_key_first($preview['rows'][0]['errors']));
    }

    public function test_old_uploads_are_deleted(): void
    {
        $preview = $this->upload('students', $this->csv([['first_name', 'last_name'], ['A', 'B']]));
        $this->travel(25)->hours();
        $this->postJson("/api/v1/import-batches/{$preview['id']}/run")->assertNotFound();
        $this->artisan('imports:purge')->expectsOutput('Deleted 1 old import file(s).')->assertSuccessful();
        $this->assertSame(0, $this->inSchool($this->school, fn () => ImportBatch::query()->count()));
    }

    public function test_checking_a_big_file_does_not_ask_the_database_once_per_row(): void
    {
        $lines = [['first_name', 'last_name', 'date_of_birth', 'class', 'section', 'guardian_name', 'guardian_phone']];

        for ($i = 0; $i < 300; $i++) {
            $lines[] = ['Child'.$i, 'Family'.intdiv($i, 2), '2018-01-'.str_pad((string) (1 + $i % 28), 2, '0', STR_PAD_LEFT), 'Grade 1', 'B', 'Parent Family'.intdiv($i, 2), '+2547'.str_pad((string) intdiv($i, 2), 8, '0', STR_PAD_LEFT)];
        }

        $file = $this->csv($lines);
        DB::enableQueryLog();
        $preview = $this->upload('students', $file);
        $queries = count(DB::getQueryLog());

        $this->assertSame(300, $preview['totals']['ready']);
        $this->assertLessThan(60, $queries, "Checking 300 rows took $queries queries.");
    }
}
