<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use RuntimeException;

/**
 * Writes a whole database to one file and loads it back. Used by the live demo reset and by
 * backups. MySQL / MariaDB use their own dump tools (the password goes in a private temporary
 * file, never on the command line); SQLite copies its database file.
 */
final class DatabaseDump
{
    /** Writes the database of $connection to $file. */
    public function dump(string $connection, string $file): void
    {
        $config = $this->config($connection);
        @mkdir(dirname($file), 0700, true);

        if ($config['driver'] === 'sqlite') {
            @unlink($file);
            // VACUUM INTO makes a clean, consistent copy even while the database is in use.
            DB::connection($connection)->statement('VACUUM INTO ?', [$file]);

            return;
        }

        $tool = $this->tool(['mariadb-dump', 'mysqldump']);
        // MySQL's own dump tool asks for things MariaDB does not have, and writes GTID lines a
        // normal user cannot load; these two switches turn that off. MariaDB's tool does not know them.
        $mysqlOnly = str_contains(Process::run([$tool, '--version'])->output(), 'MariaDB')
            ? [] : ['--column-statistics=0', '--set-gtid-purged=OFF'];

        $this->withLoginFile($config, function (string $loginFile) use ($config, $file, $tool, $mysqlOnly): void {
            $result = Process::timeout(3600)->run([
                $tool,
                '--defaults-extra-file='.$loginFile,
                ...$mysqlOnly,
                '--single-transaction',
                '--quick',
                '--no-tablespaces',
                '--add-drop-table',
                '--default-character-set=utf8mb4',
                '--result-file='.$file,
                $config['database'],
            ]);

            if ($result->failed()) {
                @unlink($file);
                throw new RuntimeException('Database dump failed: '.trim($result->errorOutput()));
            }
        });
        @chmod($file, 0600);
    }

    /** Replaces the database of $connection with the one in $file. */
    public function load(string $connection, string $file): void
    {
        if (! is_file($file) || filesize($file) === 0) {
            throw new RuntimeException("Nothing to load: [$file] is missing or empty.");
        }

        $config = $this->config($connection);

        if ($config['driver'] === 'sqlite') {
            DB::disconnect($connection);

            if (! copy($file, $config['database'])) {
                throw new RuntimeException('Could not copy the SQLite database.');
            }

            return;
        }

        $this->withLoginFile($config, function (string $loginFile) use ($config, $file): void {
            $input = fopen($file, 'rb');

            if ($input === false) {
                throw new RuntimeException("Cannot read [$file].");
            }

            try {
                $result = Process::timeout(3600)->input($input)->run([
                    $this->tool(['mariadb', 'mysql']),
                    '--defaults-extra-file='.$loginFile,
                    '--default-character-set=utf8mb4',
                    $config['database'],
                ]);
            } finally {
                fclose($input);
            }

            if ($result->failed()) {
                throw new RuntimeException('Database load failed: '.trim($result->errorOutput()));
            }
        });
        DB::purge($connection);
    }

    /**
     * @return array{driver: string, database: string, host: string, port: string, username: string, password: string}
     */
    private function config(string $connection): array
    {
        $config = config("database.connections.$connection");

        if (! is_array($config) || ! in_array($config['driver'] ?? null, ['sqlite', 'mysql', 'mariadb'], true)) {
            throw new RuntimeException("Connection [$connection] is not SQLite, MySQL or MariaDB.");
        }

        $database = (string) ($config['database'] ?? '');

        if ($database === '' || $database === ':memory:') {
            throw new RuntimeException("Connection [$connection] has no database to dump.");
        }

        return [
            'driver' => (string) $config['driver'],
            'database' => $database,
            'host' => (string) ($config['host'] ?? '127.0.0.1'),
            'port' => (string) ($config['port'] ?? '3306'),
            'username' => (string) ($config['username'] ?? ''),
            'password' => (string) ($config['password'] ?? ''),
        ];
    }

    /**
     * @param  array{driver: string, database: string, host: string, port: string, username: string, password: string}  $config
     * @param  callable(string): void  $run
     */
    private function withLoginFile(array $config, callable $run): void
    {
        $file = tempnam(sys_get_temp_dir(), 'schoolms-db-');

        if ($file === false) {
            throw new RuntimeException('Cannot make a temporary file.');
        }

        chmod($file, 0600);
        $quote = fn (string $value): string => '"'.addcslashes($value, '\\"').'"';
        file_put_contents($file, "[client]\nhost=".$quote($config['host'])."\nport=".$quote($config['port'])
            ."\nuser=".$quote($config['username'])."\npassword=".$quote($config['password'])."\n");

        try {
            $run($file);
        } finally {
            @unlink($file);
        }
    }

    /**
     * @param  list<string>  $names
     */
    private function tool(array $names): string
    {
        foreach ($names as $name) {
            $path = Process::run(['sh', '-c', 'command -v '.escapeshellarg($name)])->output();

            if (trim($path) !== '') {
                return trim($path);
            }
        }

        throw new RuntimeException('Not installed: '.implode(' or ', $names).'. Install the MySQL or MariaDB client.');
    }
}
