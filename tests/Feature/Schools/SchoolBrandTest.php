<?php

declare(strict_types=1);

namespace Tests\Feature\Schools;

use App\Access\DefaultRoles;
use App\Models\School;
use App\Models\User;
use App\Schools\SchoolBrand;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class SchoolBrandTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->school = $this->makeSchool();
        $this->owner = $this->withRole($this->school, DefaultRoles::OWNER);
        $this->actingAs($this->owner)->fromApp();
    }

    private function upload(string $name, string $bytes): UploadedFile
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'up');
        file_put_contents($path, $bytes);

        return new UploadedFile($path, $name, null, null, true);
    }

    private function png(int $w, int $h): string
    {
        $image = imagecreatetruecolor($w, $h);
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    public function test_the_owner_sets_the_colour_and_logo_and_everyone_in_the_school_sees_the_logo(): void
    {
        $this->patchJson('/api/v1/school', ['brand_color' => '#1e40af'])->assertOk()->assertJsonPath('brand_color', '#1e40af')->assertJsonPath('logo', false);
        $this->patchJson('/api/v1/school', ['brand_color' => 'blue'])->assertJsonValidationErrors('brand_color');
        $this->patchJson('/api/v1/school', ['brand_color' => '#12345'])->assertJsonValidationErrors('brand_color');

        $this->post('/api/v1/school/logo', ['logo' => $this->upload('logo.png', $this->png(400, 120))], ['Accept' => 'application/json'])->assertOk();
        $this->getJson('/api/v1/school')->assertJsonPath('logo', true);
        $this->assertSame(1, count(Storage::disk('local')->allFiles()));

        // Kept in its shape (not cut square), as WebP, and put inside PDFs as a data URI.
        $brand = app(SchoolBrand::class);
        $this->inSchool($this->school, function () use ($brand): void {
            $school = $this->school->refresh();
            $this->assertSame('#1E40AF', $brand->color($school));
            $uri = (string) $brand->logoDataUri($school);
            $this->assertStringStartsWith('data:image/webp;base64,', $uri);
            $size = getimagesizefromstring((string) base64_decode(substr($uri, strlen('data:image/webp;base64,')), true));
            $this->assertNotFalse($size);
            $this->assertSame(400 / 120, $size[0] / $size[1]);
        });

        // A teacher sees it; a parent too (it is on their report cards).
        $this->switchTo($this->withRole($this->school, DefaultRoles::TEACHER))->fromApp();
        $this->get('/api/v1/school/logo')->assertOk()->assertHeader('Content-Type', 'image/webp');
        $this->post('/api/v1/school/logo', ['logo' => $this->upload('logo.png', $this->png(10, 10))], ['Accept' => 'application/json'])->assertForbidden();

        // A new logo replaces the old file; removing deletes it.
        $this->switchTo($this->owner)->fromApp();
        $this->post('/api/v1/school/logo', ['logo' => $this->upload('new.png', $this->png(200, 200))], ['Accept' => 'application/json'])->assertOk();
        $this->assertSame(1, count(Storage::disk('local')->allFiles()));
        $this->deleteJson('/api/v1/school/logo')->assertOk();
        $this->assertSame(0, count(Storage::disk('local')->allFiles()));
        $this->get('/api/v1/school/logo')->assertNotFound();
        $this->inSchool($this->school, fn () => $this->assertNull($brand->logoDataUri($this->school->refresh())));
    }

    public function test_only_pictures_are_logos_and_other_schools_never_see_it(): void
    {
        $this->post('/api/v1/school/logo', ['logo' => $this->upload('logo.pdf', "%PDF-1.4\n%%EOF\n")], ['Accept' => 'application/json'])
            ->assertJsonPath('errors.logo.0', 'The logo must be a picture (JPG, PNG or WebP).');
        $this->assertSame(0, count(Storage::disk('local')->allFiles()));

        $this->post('/api/v1/school/logo', ['logo' => $this->upload('logo.png', $this->png(100, 50))], ['Accept' => 'application/json'])->assertOk();
        $other = $this->makeSchool();
        $this->switchTo($this->withRole($other, DefaultRoles::OWNER))->fromApp();
        $this->get('/api/v1/school/logo')->assertNotFound();
        $this->inSchool($other, fn () => $this->assertSame(SchoolBrand::DEFAULT_COLOR, app(SchoolBrand::class)->color($other)));
    }
}
