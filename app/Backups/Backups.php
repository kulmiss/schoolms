<?php

declare(strict_types=1);

namespace App\Backups;

use App\Support\DatabaseDump;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use RuntimeException;

/**
 * Backups (brief §9): every day one encrypted file with the whole database and the private
 * school files; every week that file also goes to the owner's Telegram, in parts below
 * Telegram's 50 MB limit. The key is never sent with it.
 */
final class Backups
{
    /** Telegram bots may send files up to 50 MB; parts stay well below. */
    public const TELEGRAM_PART = 45 * 1024 * 1024;

    /** The part size (smaller only in tests). */
    private function partSize(): int
    {
        $size = (int) config('schoolms.backups.telegram_part', self::TELEGRAM_PART);

        return $size > 0 && $size <= self::TELEGRAM_PART ? $size : self::TELEGRAM_PART;
    }

    public function __construct(private readonly DatabaseDump $dump) {}

    public function directory(): string
    {
        $path = (string) config('schoolms.backups.path');

        return $path !== '' ? rtrim($path, '/') : storage_path('app/backups');
    }

    /** Makes today's backup and returns its path. */
    public function run(): string
    {
        $cipher = BackupCipher::fromConfig();
        $dir = $this->directory();
        @mkdir($dir, 0700, true);
        $work = $dir.'/.work-'.bin2hex(random_bytes(4));
        mkdir($work, 0700);

        try {
            $this->dump->dump((string) config('database.default'), $work.'/database.sql');
            $archive = $work.'/backup.tar.gz';
            $files = storage_path('app/private');
            $parts = ['-C', $work, 'database.sql'];

            if (is_dir($files)) {
                $parts = [...$parts, '-C', dirname($files), basename($files)];
            }

            $result = Process::timeout(3600)->run(['tar', '-czf', $archive, ...$parts]);

            if ($result->failed()) {
                throw new RuntimeException('Packing the backup failed: '.trim($result->errorOutput()));
            }

            $name = 'schoolms-'.now()->utc()->format('Y-m-d-His').'.tar.gz.enc';
            $cipher->encrypt($archive, $work.'/'.$name);

            if (! rename($work.'/'.$name, $dir.'/'.$name)) {
                throw new RuntimeException('Could not save the backup.');
            }

            return $dir.'/'.$name;
        } finally {
            Process::run(['rm', '-rf', $work]);
        }
    }

    /**
     * All backups, newest first.
     *
     * @return list<string>
     */
    public function all(): array
    {
        $files = glob($this->directory().'/schoolms-*.tar.gz.enc') ?: [];
        rsort($files);

        return $files;
    }

    public function latest(): ?string
    {
        return $this->all()[0] ?? null;
    }

    /**
     * Keeps every backup of the last N days, and one a week (the Sunday one, UTC) for the
     * last M weeks; deletes the rest. Returns how many were deleted.
     */
    public function prune(): int
    {
        $days = (int) config('schoolms.backups.keep_days');
        $weeks = (int) config('schoolms.backups.keep_weeks');
        $deleted = 0;
        $latest = $this->latest();

        foreach ($this->all() as $file) {
            if (preg_match('/schoolms-(\d{4}-\d{2}-\d{2})-\d{6}\.tar\.gz\.enc$/', $file, $m) !== 1 || $file === $latest) {
                continue;
            }

            $day = CarbonImmutable::createFromFormat('!Y-m-d', $m[1], 'UTC');

            if (! $day instanceof CarbonImmutable) {
                continue;
            }

            $age = (int) floor($day->diffInDays(CarbonImmutable::now('UTC')->startOfDay(), true));
            $keep = $age < $days || ($day->isSunday() && $age < $weeks * 7);

            if (! $keep && @unlink($file)) {
                $deleted++;
            }
        }

        return $deleted;
    }

    /** Opens a backup with the key into a plain .tar.gz (for a restore or the restore test). */
    public function open(string $file, string $to): void
    {
        BackupCipher::fromConfig()->decrypt($file, $to);
    }

    /**
     * Sends a backup to the owner's Telegram in parts. Returns the number of parts sent.
     */
    public function sendToTelegram(string $file): int
    {
        $token = (string) config('schoolms.platform_alerts.telegram_bot_token');
        $chat = (string) config('schoolms.platform_alerts.telegram_chat_id');

        if ($token === '' || $chat === '') {
            throw new RuntimeException('Telegram is not set up (SCHOOLMS_TELEGRAM_BOT_TOKEN and SCHOOLMS_TELEGRAM_CHAT_ID).');
        }

        $size = (int) filesize($file);
        $part = $this->partSize();
        $count = max(1, (int) ceil($size / $part));
        $in = fopen($file, 'rb');

        if ($in === false) {
            throw new RuntimeException("Cannot read [$file].");
        }

        try {
            for ($i = 1; $i <= $count; $i++) {
                $piece = '';

                while (($left = $part - strlen($piece)) > 0 && ! feof($in)) {
                    $piece .= (string) fread($in, $left);
                }

                $name = basename($file).($count > 1 ? sprintf('.part%02d', $i) : '');
                $caption = 'SchoolMS backup '.basename($file).($count > 1 ? " — part $i of $count" : '')
                    .'. Encrypted; the key is not in Telegram.'.($count > 1 ? ' Join the parts in order before opening.' : '');

                try {
                    $response = Http::timeout(300)
                        ->attach('document', $piece, $name)
                        ->post('https://api.telegram.org/bot'.$token.'/sendDocument', ['chat_id' => $chat, 'caption' => $caption]);
                } catch (ConnectionException) {
                    // The error text holds the address, and the address holds the bot token: never log it.
                    throw new RuntimeException('Telegram could not be reached.');
                }

                if ($response->failed()) {
                    throw new RuntimeException("Telegram refused part $i of $count (HTTP ".$response->status().').');
                }
            }
        } finally {
            fclose($in);
        }

        return $count;
    }
}
