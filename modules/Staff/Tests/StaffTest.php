<?php

declare(strict_types=1);

namespace Modules\Staff\Tests;

use App\Access\DefaultRoles;
use App\Models\ActivityEntry;
use App\Models\Membership;
use App\Models\School;
use App\Models\StoredFile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Staff\Models\StaffProfile;
use Tests\TestCase;

final class StaffTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->school = $this->makeSchool(['code' => 'HS']);
        $this->owner = $this->withRole($this->school, DefaultRoles::OWNER);
        $this->actingAs($this->owner)->fromApp();
    }

    private function membership(User $user): string
    {
        return $this->inSchool($this->school, fn () => (string) Membership::query()->where('user_id', $user->id)->value('ulid'));
    }

    private function pdf(): UploadedFile
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'up');
        file_put_contents($path, "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n1 0 obj<<>>endobj\n%%EOF\n");

        return new UploadedFile($path, 'contract.pdf', null, null, true);
    }

    public function test_staff_get_a_record_with_a_number_as_soon_as_they_get_a_staff_role(): void
    {
        $teacher = $this->withRole($this->school, DefaultRoles::TEACHER, User::factory()->create(['name' => 'Tigist Haile']));
        $parent = $this->withRole($this->school, DefaultRoles::PARENT);

        $numbers = $this->inSchool($this->school, fn () => StaffProfile::query()->orderBy('id')->pluck('staff_no')->all());
        $this->assertSame(['HS-S0001', 'HS-S0002'], $numbers, 'Owner and teacher; never the parent.');

        $rows = $this->getJson('/api/v1/staff')->assertOk()->json('data');
        $this->assertContains('Tigist Haile', array_column($rows, 'name'));
        $this->assertSame(2, count($rows));
        $this->getJson('/api/v1/staff?search=HS-S0002')->assertJsonPath('data.0.name', 'Tigist Haile');
        $this->getJson('/api/v1/staff/'.$this->membership($parent))->assertNotFound();
        $this->getJson('/api/v1/staff/'.$this->membership($teacher))->assertOk()->assertJsonPath('staff_no', 'HS-S0002');
    }

    public function test_work_details_personal_details_and_qualifications_follow_rights(): void
    {
        $teacher = $this->withRole($this->school, DefaultRoles::TEACHER);
        $url = '/api/v1/staff/'.$this->membership($teacher);

        $this->putJson($url, [
            'job_title' => ' Maths teacher ', 'employment_type' => 'full_time', 'started_on' => '2024-09-01',
            'date_of_birth' => '1990-05-01', 'national_id' => 'ID-77', 'emergency_name' => 'Abebe', 'emergency_phone' => '+251 911 000 000',
            'qualifications' => [['title' => 'BSc Mathematics', 'institution' => 'Addis Ababa University', 'year' => 2012]],
        ])->assertOk()->assertJsonPath('job_title', 'Maths teacher')->assertJsonPath('personal.national_id', 'ID-77')
            ->assertJsonPath('qualifications.0.year', 2012);
        $this->putJson($url, ['ended_on' => '2020-01-01', 'started_on' => '2024-09-01'])->assertStatus(422);

        // The log never shows personal details.
        $changes = $this->inSchool($this->school, fn () => ActivityEntry::query()->where('subject_type', 'staff')->where('action', 'staff.updated')->latest('seq')->firstOrFail()->changes);
        $this->assertSame(['masked' => true], $changes['national_id']);

        // Principal: sees personal details but may not change them; the vice principal does not see them.
        $principal = $this->withRole($this->school, DefaultRoles::PRINCIPAL);
        $this->switchTo($principal)->fromApp()->getJson($url)->assertJsonPath('personal.national_id', 'ID-77')->assertJsonPath('can.edit_personal', false);
        $this->putJson($url, ['national_id' => 'X'])->assertForbidden();
        $this->putJson($url, ['job_title' => 'Head of Maths'])->assertOk()->assertJsonPath('job_title', 'Head of Maths');
        $vice = $this->withRole($this->school, DefaultRoles::VICE_PRINCIPAL);
        $this->switchTo($vice)->fromApp()->getJson($url)->assertJsonPath('personal', null)->assertJsonPath('bank', null);
        $this->putJson($url, ['job_title' => 'X'])->assertForbidden();

        // Teachers do not see staff records.
        $this->switchTo($teacher)->fromApp()->getJson('/api/v1/staff')->assertForbidden();
    }

    public function test_bank_details_are_encrypted_hidden_and_kept_by_the_accountant(): void
    {
        $teacher = $this->withRole($this->school, DefaultRoles::TEACHER);
        $url = '/api/v1/staff/'.$this->membership($teacher);
        $accountant = $this->withRole($this->school, DefaultRoles::ACCOUNTANT);

        $this->switchTo($accountant)->fromApp()->putJson("$url/bank", ['bank_name' => 'Awash Bank', 'account_number' => '1000 2233 4455'])
            ->assertOk()->assertJsonPath('bank.account_number', '1000 2233 4455')->assertJsonPath('can.edit_bank', true);
        $this->putJson("$url/bank", ['account_number' => '<script>'])->assertStatus(422);

        $raw = DB::table('staff_bank_details')->first();
        $this->assertNotNull($raw);
        $this->assertStringNotContainsString('2233', (string) $raw->account_number);
        $changes = $this->inSchool($this->school, fn () => ActivityEntry::query()->where('action', 'staff.bank_changed')->firstOrFail()->changes);
        $this->assertSame(['account_number' => ['masked' => true], 'bank_name' => ['masked' => true]], $changes);

        // The principal and registrar never see or change bank details; the owner does.
        $principal = $this->withRole($this->school, DefaultRoles::PRINCIPAL);
        $this->switchTo($principal)->fromApp()->getJson($url)->assertJsonPath('bank', null);
        $this->putJson("$url/bank", ['bank_name' => 'X'])->assertForbidden();
        $this->switchTo($this->owner)->fromApp()->getJson($url)->assertJsonPath('bank.bank_name', 'Awash Bank');
    }

    public function test_contracts_are_private_files_for_allowed_staff(): void
    {
        $teacher = $this->withRole($this->school, DefaultRoles::TEACHER);
        $url = '/api/v1/staff/'.$this->membership($teacher);

        $doc = $this->post("$url/documents", ['file' => $this->pdf(), 'type' => 'contract', 'title' => 'Contract 2026', 'starts_on' => '2026-09-01', 'ends_on' => '2027-08-31'])
            ->assertCreated()->assertJsonPath('ends_on', '2027-08-31')->json('id');
        $this->post("$url/documents", ['file' => $this->pdf(), 'type' => 'contract', 'title' => 'Bad', 'starts_on' => '2026-09-01', 'ends_on' => '2026-01-01'], ['Accept' => 'application/json'])
            ->assertStatus(422);
        $this->assertSame(1, $this->inSchool($this->school, fn () => StoredFile::query()->count()), 'A refused upload stores nothing.');

        $this->get("/api/v1/staff-documents/$doc/download")->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $vice = $this->withRole($this->school, DefaultRoles::VICE_PRINCIPAL);
        $this->switchTo($vice)->fromApp()->get("/api/v1/staff-documents/$doc/download")->assertForbidden();
        $this->getJson($url)->assertJsonPath('documents', null);

        $other = $this->makeSchool(['code' => 'OS']);
        $stranger = $this->withRole($other, DefaultRoles::OWNER);
        $this->switchTo($stranger)->fromApp()->get("/api/v1/staff-documents/$doc/download")->assertNotFound();

        // Deleted: to the bin; deleted forever: the file goes too.
        $this->switchTo($this->owner)->fromApp()->deleteJson("/api/v1/staff-documents/$doc")->assertOk();
        $this->get("/api/v1/staff-documents/$doc/download")->assertNotFound();
        $this->deleteJson("/api/v1/recycle-bin/staff_document/$doc", ['confirm' => 'CONFIRM'])->assertOk();
        $this->assertSame([], Storage::disk('local')->allFiles());
    }
}
