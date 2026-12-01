<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use ReflectionClass;
use Symfony\Component\Finder\Finder;

/**
 * Finds every Eloquent model that belongs to a school, in app/ and modules/.
 */
final class TenantModels
{
    /**
     * @return list<class-string<Model>>
     */
    public static function all(): array
    {
        $models = [];
        // Works before the app boots (PHPUnit data providers run first).
        $base = dirname(__DIR__, 2);
        $roots = array_filter([$base.'/app', $base.'/modules'], is_dir(...));

        // Class files are StudlyCase; this skips migrations (2026_...) and route files (api.php),
        // which must never be loaded twice.
        foreach ((new Finder)->files()->in($roots)->name('/^[A-Z][A-Za-z0-9]*\.php$/') as $file) {
            $relative = Str::of($file->getRealPath())->after($base.DIRECTORY_SEPARATOR)->replaceLast('.php', '');
            $class = $relative->startsWith('app')
                ? 'App\\'.$relative->after('app'.DIRECTORY_SEPARATOR)->replace(DIRECTORY_SEPARATOR, '\\')
                : 'Modules\\'.$relative->after('modules'.DIRECTORY_SEPARATOR)->replace(DIRECTORY_SEPARATOR, '\\');

            if (! class_exists((string) $class)) {
                continue;
            }

            $reflection = new ReflectionClass((string) $class);

            if ($reflection->isAbstract() || ! $reflection->isSubclassOf(Model::class)) {
                continue;
            }

            if (in_array(BelongsToSchool::class, self::traitsOf($reflection), true)) {
                /** @var class-string<Model> $name */
                $name = $reflection->getName();
                $models[] = $name;
            }
        }

        sort($models);

        return $models;
    }

    /**
     * @param  ReflectionClass<object>  $class
     * @return list<string>
     */
    private static function traitsOf(ReflectionClass $class): array
    {
        $traits = [];

        do {
            $traits = [...$traits, ...array_keys(class_uses($class->getName()) ?: [])];
        } while ($class = $class->getParentClass());

        return $traits;
    }
}
