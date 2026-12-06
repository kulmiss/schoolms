<?php

declare(strict_types=1);

namespace App\Backups;

use App\Support\DatabaseDump;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use RuntimeException;

/** Opens a backup and loads it into a database (and, when asked, puts the files back). */
final class Restore
{
    public function __construct(private readonly Backups $backups, private readonly DatabaseDump $dump) {}

    /**
     * A connection like the main one but to another database (the restore test's).
     */
    public static function connectionTo(string $database, string $name = 'backup_check'): string
    {
        $base = (array) config('database.connections.'.config('database.default'));
        config(["database.connections.$name" => ['database' => $database] + $base]);
        DB::purge($name);

        return $name;
    }

    /** Tables in that connection's own database (MySQL lists every database the user may see). */
    public static function tableCount(string $connection): int
    {
        $db = DB::connection($connection);
        $schema = $db->getDriverName() === 'sqlite' ? null : $db->getDatabaseName();

        return count($db->getSchemaBuilder()->getTableListing($schema, false));
    }

    /**
     * @return array{tables: int, schools: int, users: int, migrations: int, files: int}
     */
    public function run(string $file, string $connection, bool $withFiles): array
    {
        $work = sys_get_temp_dir().'/schoolms-restore-'.bin2hex(random_bytes(4));
        mkdir($work, 0700);

        try {
            $this->backups->open($file, $work.'/backup.tar.gz');
            $result = Process::timeout(3600)->run(['tar', '-xzf', $work.'/backup.tar.gz', '-C', $work]);

            if ($result->failed() || ! is_file($work.'/database.sql')) {
                throw new RuntimeException('The backup could not be unpacked: '.trim($result->errorOutput()));
            }

            $this->dump->load($connection, $work.'/database.sql');
            $files = 0;

            if ($withFiles && is_dir($work.'/private')) {
                $target = storage_path('app/private');
                @mkdir($target, 0700, true);
                // Puts the backup's files back; files that are not in the backup are left alone.
                $copy = Process::timeout(3600)->run(['cp', '-a', $work.'/private/.', $target]);

                if ($copy->failed()) {
                    throw new RuntimeException('The files could not be put back: '.trim($copy->errorOutput()));
                }

                $files = (int) trim(Process::run(['sh', '-c', 'find '.escapeshellarg($work.'/private').' -type f | wc -l'])->output());
            }

            $db = DB::connection($connection);

            return [
                'tables' => self::tableCount($connection),
                'schools' => (int) $db->table('schools')->count(),
                'users' => (int) $db->table('users')->count(),
                'migrations' => (int) $db->table('migrations')->count(),
                'files' => $files,
            ];
        } finally {
            Process::run(['rm', '-rf', $work]);
        }
    }
}
