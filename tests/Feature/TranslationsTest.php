<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Access\Catalog;
use App\Access\DefaultRoles;
use App\Imports\ImportRegistry;
use App\Modules\ModuleRegistry;
use App\RecycleBin\RecycleBin;
use App\Settings\SchoolSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Tests\TestCase;

/**
 * Every text key that the server sends to people must have an English text,
 * so a module can never show raw keys like "permissions.academic_view".
 */
final class TranslationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_permission_field_and_bin_type_has_an_english_name(): void
    {
        $catalog = app(Catalog::class);
        $keys = [...array_values($catalog->permissions()), ...array_values($catalog->fields())];

        foreach (app(RecycleBin::class)->all() as $type) {
            $keys[] = $type->label;
        }

        foreach ($keys as $key) {
            $this->assertNotSame($key, __($key), "Missing English text for [$key] in lang/en.json.");
        }
    }

    public function test_every_import_name_column_and_help_has_an_english_text(): void
    {
        $school = $this->makeSchool();
        $owner = $this->withRole($school, DefaultRoles::OWNER);

        $this->inSchool($school, function () use ($owner): void {
            // Typed numbers add the student number column.
            app(SchoolSettings::class)->update(['students.id_mode' => 'manual']);

            foreach (app(ImportRegistry::class)->all() as $importer) {
                $keys = [$importer->label()];

                foreach ($importer->columns($owner) as $column) {
                    $keys[] = $column->label;

                    if ($column->help !== null) {
                        $keys[] = $column->help;
                    }
                }

                foreach ($keys as $key) {
                    $this->assertNotSame($key, __($key), "Missing English text for [$key] in lang/en.json.");
                }
            }
        });
    }

    public function test_every_module_menu_label_exists_in_the_app_texts(): void
    {
        $texts = json_decode((string) file_get_contents(resource_path('js/i18n/locales/en.json')), true);
        $this->assertIsArray($texts);

        // Modules may bring their own screen texts (resources/js/modules/<key>/locales/en.json).
        foreach (glob(resource_path('js/modules/*/locales/en.json')) ?: [] as $file) {
            $texts = array_replace_recursive($texts, (array) json_decode((string) file_get_contents($file), true));
        }

        foreach (app(ModuleRegistry::class)->all() as $module) {
            foreach ($module->menu as $item) {
                $this->assertIsString(Arr::get($texts, $item['label']), "Missing app text [{$item['label']}] for the {$module->key} menu.");
            }
        }
    }
}
