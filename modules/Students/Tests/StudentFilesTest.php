<?php

declare(strict_types=1);

namespace Modules\Students\Tests;

use App\Access\DefaultRoles;
use App\Models\ActivityEntry;
use App\Models\Plan;
use App\Models\Role;
use App\Models\School;
use App\Models\StoredFile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Modules\Students\Models\StudentDocument;
use Tests\TestCase;

final class StudentFilesTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private User $owner;

    private string $student;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->school = $this->makeSchool(['code' => 'HS']);
        $this->owner = $this->withRole($this->school, DefaultRoles::OWNER);
        $this->student = (string) $this->actingAs($this->owner)->fromApp()->postJson('/api/v1/students', [
            'first_name' => 'Amina', 'last_name' => 'Yusuf', 'admitted_on' => '2026-09-01',
        ])->assertCreated()->json('id');
    }

    /** A real picture, as file bytes. */
    private function picture(int $w, int $h, string $type = 'png'): string
    {
        $image = imagecreatetruecolor($w, $h);
        imagefilledrectangle($image, 0, 0, intdiv($w, 2), $h, (int) imagecolorallocate($image, 255, 0, 0));
        ob_start();
        $type === 'png' ? imagepng($image) : imagejpeg($image);

        return (string) ob_get_clean();
    }

    private function upload(string $name, string $bytes): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'up');
        file_put_contents((string) $path, $bytes);

        return new UploadedFile((string) $path, $name, null, null, true);
    }

    private function pdf(int $bytes = 2000): string
    {
        return "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n".str_repeat('0', max(0, $bytes - 20))."\n%%EOF\n";
    }

    /** All files on the private disk. */
    private function filesOnDisk(): int
    {
        return count(Storage::disk('local')->allFiles());
    }

    public function test_a_photo_is_cut_square_saved_as_webp_and_only_shown_after_a_check(): void
    {
        $photo = $this->post("/api/v1/students/{$this->student}/photo", ['photo' => $this->upload('me.png', $this->picture(300, 150))])
            ->assertOk()->json('photo');
        $this->getJson("/api/v1/students/{$this->student}")->assertJsonPath('photo', $photo);

        $response = $this->get("/api/v1/students/{$this->student}/photo")->assertOk()
            ->assertHeader('Content-Type', 'image/webp')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $size = getimagesizefromstring((string) $response->streamedContent());
        $this->assertSame([150, 150], [$size[0] ?? 0, $size[1] ?? 0]);

        // Kept under the school's own folder on the private disk; Laravel's file route is off.
        $file = $this->inSchool($this->school, fn () => StoredFile::query()->firstOrFail());
        $this->assertStringStartsWith('schools/'.$this->school->ulid.'/students/photos/', $file->path);
        $this->assertFalse(Route::has('storage.local'));

        // The accountant (sees all students) may see it; a teacher of other classes and a parent may not.
        $accountant = $this->withRole($this->school, DefaultRoles::ACCOUNTANT);
        $this->switchTo($accountant)->fromApp()->get("/api/v1/students/{$this->student}/photo")->assertOk();
        $teacher = $this->withRole($this->school, DefaultRoles::TEACHER);
        $this->switchTo($teacher)->fromApp()->get("/api/v1/students/{$this->student}/photo")->assertNotFound();
        $parent = $this->withRole($this->school, DefaultRoles::PARENT);
        $this->switchTo($parent)->fromApp()->get("/api/v1/students/{$this->student}/photo")->assertForbidden();
    }

    public function test_a_new_photo_replaces_the_old_file_and_removing_deletes_it(): void
    {
        $this->post("/api/v1/students/{$this->student}/photo", ['photo' => $this->upload('a.png', $this->picture(50, 50))])->assertOk();
        $this->post("/api/v1/students/{$this->student}/photo", ['photo' => $this->upload('b.jpg', $this->picture(80, 60, 'jpg'))])->assertOk();
        $this->assertSame(1, $this->filesOnDisk());
        $this->assertSame(1, $this->inSchool($this->school, fn () => StoredFile::query()->count()));

        $this->deleteJson("/api/v1/students/{$this->student}/photo")->assertOk()->assertJsonPath('photo', null);
        $this->assertSame(0, $this->filesOnDisk());
        $this->get("/api/v1/students/{$this->student}/photo")->assertNotFound();
        $this->assertSame(['student.photo_changed', 'student.photo_changed', 'student.photo_removed'], $this->inSchool($this->school, fn () => ActivityEntry::query()->where('action', 'like', 'student.photo%')->orderBy('id')->pluck('action')->all()));
    }

    public function test_only_real_pictures_are_taken_as_photos(): void
    {
        // The type is read from the content, not the name.
        $this->post("/api/v1/students/{$this->student}/photo", ['photo' => $this->upload('fake.jpg', 'just text')], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonValidationErrors('photo');
        $this->post("/api/v1/students/{$this->student}/photo", ['photo' => $this->upload('doc.png', $this->pdf())], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonValidationErrors('photo');
        $this->assertSame(0, $this->filesOnDisk());
    }

    public function test_medical_notes_are_encrypted_logged_without_text_and_follow_field_rights(): void
    {
        $this->putJson("/api/v1/students/{$this->student}/medical", ['blood_group' => 'O+', 'allergies' => 'Peanuts', 'notes' => ' '])
            ->assertOk()->assertJsonPath('has_alert', true)->assertJsonPath('allergies', 'Peanuts')->assertJsonPath('notes', null);
        $this->putJson("/api/v1/students/{$this->student}/medical", ['blood_group' => 'Z'])->assertStatus(422);

        $raw = DB::table('student_medical')->first();
        $this->assertNotNull($raw);
        $this->assertStringNotContainsString('Peanuts', (string) $raw->allergies);

        $changes = $this->inSchool($this->school, fn () => ActivityEntry::query()->where('action', 'student.medical_changed')->firstOrFail()->changes);
        $this->assertSame(['allergies' => ['masked' => true], 'blood_group' => ['masked' => true]], $changes);

        // Clearing the allergies and conditions ends the alert.
        $this->putJson("/api/v1/students/{$this->student}/medical", ['blood_group' => 'O+'])->assertOk()->assertJsonPath('has_alert', false);

        // Vice principal: sees, may not change. Accountant: sees nothing.
        $vice = $this->withRole($this->school, DefaultRoles::VICE_PRINCIPAL);
        $this->switchTo($vice)->fromApp()->getJson("/api/v1/students/{$this->student}")
            ->assertJsonPath('medical.blood_group', 'O+')->assertJsonPath('can.edit_medical', false);
        $this->putJson("/api/v1/students/{$this->student}/medical", ['allergies' => 'x'])->assertForbidden();
        $accountant = $this->withRole($this->school, DefaultRoles::ACCOUNTANT);
        $this->switchTo($accountant)->fromApp()->getJson("/api/v1/students/{$this->student}")
            ->assertJsonPath('medical', null)->assertJsonPath('documents', null);

        // A field right alone is not enough to change: changing students is needed too.
        $this->inSchool($this->school, function (): void {
            $role = Role::query()->where('key', DefaultRoles::ACCOUNTANT)->firstOrFail();
            $role->field_access = ['students.medical' => 'edit'] + $role->field_access;
            $role->save();
        });
        $this->switchTo($accountant)->fromApp()->getJson("/api/v1/students/{$this->student}")
            ->assertJsonPath('medical.blood_group', 'O+')->assertJsonPath('can.edit_medical', false);
        $this->putJson("/api/v1/students/{$this->student}/medical", ['allergies' => 'x'])->assertForbidden();
    }

    public function test_documents_are_private_downloads_for_allowed_staff(): void
    {
        $doc = $this->post("/api/v1/students/{$this->student}/documents", [
            'file' => $this->upload('birth.pdf', $this->pdf()), 'type' => 'birth_certificate', 'title' => 'Birth certificate',
        ])->assertCreated()->assertJsonPath('mime', 'application/pdf')->json('id');
        $this->getJson("/api/v1/students/{$this->student}")->assertJsonPath('documents.0.title', 'Birth certificate');

        $download = $this->get("/api/v1/student-documents/$doc/download")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('attachment', (string) $download->headers->get('Content-Disposition'));
        $this->assertStringContainsString('Birth certificate.pdf', (string) $download->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF', (string) $download->streamedContent());

        // Vice principal may open it; a teacher may not; nobody may upload a type we do not know.
        $vice = $this->withRole($this->school, DefaultRoles::VICE_PRINCIPAL);
        $this->switchTo($vice)->fromApp()->get("/api/v1/student-documents/$doc/download")->assertOk();
        $this->post("/api/v1/students/{$this->student}/documents", ['file' => $this->upload('x.pdf', $this->pdf()), 'type' => 'other', 'title' => 'X'], ['Accept' => 'application/json'])->assertForbidden();
        // The accountant sees the student but has no right to documents; a teacher of other classes finds nothing.
        $accountant = $this->withRole($this->school, DefaultRoles::ACCOUNTANT);
        $this->switchTo($accountant)->fromApp()->get("/api/v1/student-documents/$doc/download")->assertForbidden();
        $teacher = $this->withRole($this->school, DefaultRoles::TEACHER);
        $this->switchTo($teacher)->fromApp()->get("/api/v1/student-documents/$doc/download")->assertNotFound();
        $this->switchTo($this->owner)->fromApp()->post("/api/v1/students/{$this->student}/documents", ['file' => $this->upload('x.pdf', $this->pdf()), 'type' => 'secret', 'title' => 'X'], ['Accept' => 'application/json'])->assertStatus(422);

        // Another school never reaches it.
        $other = $this->makeSchool(['code' => 'OS']);
        $stranger = $this->withRole($other, DefaultRoles::OWNER);
        $this->switchTo($stranger)->fromApp()->get("/api/v1/student-documents/$doc/download")->assertNotFound();
    }

    public function test_pictures_in_documents_are_turned_upright_and_saved_as_webp(): void
    {
        // A 40 × 20 phone photo that says "turn me 90° to the right" (EXIF orientation 6).
        $jpeg = $this->picture(40, 20, 'jpg');
        $tiff = "MM\x00\x2A\x00\x00\x00\x08"."\x00\x01"."\x01\x12\x00\x03\x00\x00\x00\x01\x00\x06\x00\x00"."\x00\x00\x00\x00";
        $app1 = "Exif\x00\x00".$tiff;
        $jpeg = substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($app1) + 2).$app1.substr($jpeg, 2);

        $doc = $this->post("/api/v1/students/{$this->student}/documents", [
            'file' => $this->upload('scan.jpg', $jpeg), 'type' => 'other', 'title' => 'Scan',
        ])->assertCreated()->assertJsonPath('mime', 'image/webp')->json('id');

        $bytes = (string) $this->get("/api/v1/student-documents/$doc/download")->assertOk()->streamedContent();
        $size = getimagesizefromstring($bytes);
        $this->assertSame([20, 40, IMAGETYPE_WEBP], [$size[0] ?? 0, $size[1] ?? 0, $size[2] ?? 0]);
    }

    public function test_deleted_documents_wait_in_the_bin_and_their_files_go_when_purged(): void
    {
        $doc = $this->post("/api/v1/students/{$this->student}/documents", [
            'file' => $this->upload('r.pdf', $this->pdf()), 'type' => 'previous_school', 'title' => 'Last report',
        ])->assertCreated()->json('id');

        $this->deleteJson("/api/v1/student-documents/$doc")->assertOk();
        $this->get("/api/v1/student-documents/$doc/download")->assertNotFound();
        $this->getJson("/api/v1/students/{$this->student}")->assertJsonCount(0, 'documents');
        $this->assertSame(1, $this->filesOnDisk(), 'Still kept while in the bin.');

        // People who only look at students (here: an accountant allowed into the bin) do not see documents there.
        $accountant = $this->withRole($this->school, DefaultRoles::ACCOUNTANT);
        $this->inSchool($this->school, function (): void {
            $role = Role::query()->where('key', DefaultRoles::ACCOUNTANT)->firstOrFail();
            $role->permissions = [...$role->permissions, 'recycle.view'];
            $role->save();
        });
        $types = array_column($this->switchTo($accountant)->fromApp()->getJson('/api/v1/recycle-bin')->assertOk()->json('data'), 'key');
        $this->assertContains('student', $types);
        $this->assertNotContains('student_document', $types);

        $this->switchTo($this->owner)->fromApp()->postJson("/api/v1/recycle-bin/student_document/$doc/restore")->assertOk();
        $this->get("/api/v1/student-documents/$doc/download")->assertOk();

        $this->deleteJson("/api/v1/student-documents/$doc")->assertOk();
        $this->deleteJson("/api/v1/recycle-bin/student_document/$doc", ['confirm' => 'CONFIRM'])->assertOk();
        $this->assertSame(0, $this->filesOnDisk());
        $this->assertSame(0, $this->inSchool($this->school, fn () => StoredFile::query()->count()));
    }

    public function test_purging_a_student_removes_all_their_files(): void
    {
        $this->post("/api/v1/students/{$this->student}/photo", ['photo' => $this->upload('a.png', $this->picture(50, 50))])->assertOk();
        $doc = $this->post("/api/v1/students/{$this->student}/documents", ['file' => $this->upload('r.pdf', $this->pdf()), 'type' => 'other', 'title' => 'A'])->json('id');
        $this->deleteJson("/api/v1/student-documents/$doc")->assertOk();
        $this->post("/api/v1/students/{$this->student}/documents", ['file' => $this->upload('s.pdf', $this->pdf()), 'type' => 'other', 'title' => 'B'])->assertCreated();
        $this->assertSame(3, $this->filesOnDisk());

        // While the student is in the bin, their documents cannot come back alone.
        $this->deleteJson("/api/v1/students/{$this->student}")->assertOk();
        $this->postJson("/api/v1/recycle-bin/student_document/$doc/restore")->assertStatus(409);

        $this->deleteJson("/api/v1/recycle-bin/student/{$this->student}", ['confirm' => 'CONFIRM'])->assertOk();
        $this->assertSame(0, $this->filesOnDisk());
        $this->assertSame(0, $this->inSchool($this->school, fn () => StoredFile::query()->count() + StudentDocument::query()->withTrashed()->count()));
    }

    public function test_files_must_fit_in_the_plan_storage_and_the_size_limit(): void
    {
        $plan = Plan::factory()->create(['key' => 'tiny', 'storage_mb' => 1]);
        $this->school->forceFill(['plan_id' => $plan->id])->save();

        $this->post("/api/v1/students/{$this->student}/documents", ['file' => $this->upload('a.pdf', $this->pdf(700_000)), 'type' => 'other', 'title' => 'A'])->assertCreated();
        $this->post("/api/v1/students/{$this->student}/documents", ['file' => $this->upload('b.pdf', $this->pdf(500_000)), 'type' => 'other', 'title' => 'B'], ['Accept' => 'application/json'])
            ->assertStatus(402);
        $this->assertSame(1, $this->filesOnDisk(), 'A refused upload leaves nothing behind.');

        $plan->forceFill(['storage_mb' => null])->save();
        $this->post("/api/v1/students/{$this->student}/documents", ['file' => $this->upload('big.pdf', $this->pdf(10 * 1024 * 1024 + 10)), 'type' => 'other', 'title' => 'Big'], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonValidationErrors('file');
    }
}
