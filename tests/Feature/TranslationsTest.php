<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Access\Catalog;
use App\Modules\ModuleRegistry;
use App\RecycleBin\RecycleBin;
use Illuminate\Support\Arr;
use Tests\TestCase;

/**
 * Every text key that the server sends to people must have an English text,
 * so a module can never show raw keys like "permissions.academic_view".
 */
final class TranslationsTest extends TestCase
{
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

    public function test_every_module_menu_label_exists_in_the_app_texts(): void
    {
        $texts = json_decode((string) file_get_contents(resource_path('js/i18n/locales/en.json')), true);
        $this->assertIsArray($texts);

        foreach (app(ModuleRegistry::class)->all() as $module) {
            foreach ($module->menu as $item) {
                $this->assertIsString(Arr::get($texts, $item['label']), "Missing app text [{$item['label']}] for the {$module->key} menu.");
            }
        }
    }
}
