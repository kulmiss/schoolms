<?php

declare(strict_types=1);

namespace App\Backups;

use RuntimeException;

/**
 * Encrypts and decrypts backup files in pieces of 1 MiB, so files of any size use little memory.
 *
 * Format: "SMSB1" + 8 random bytes (file id), then pieces: [4-byte length][16-byte tag][data].
 * Each piece is AES-256-GCM with its own nonce (file id + piece number); the piece number and
 * "last piece" are signed too, so pieces cannot be swapped, dropped or cut off unnoticed.
 * The key (SCHOOLMS_BACKUP_KEY) is never stored with the backups.
 */
final class BackupCipher
{
    private const MAGIC = 'SMSB1';

    private const PIECE = 1_048_576;

    private const CIPHER = 'aes-256-gcm';

    public function __construct(private readonly string $key)
    {
        if (strlen($key) !== 32) {
            throw new RuntimeException('The backup key must be 32 bytes (SCHOOLMS_BACKUP_KEY, base64).');
        }
    }

    /** The key from the settings, or an error that says how to make one. */
    public static function fromConfig(): self
    {
        $value = (string) config('schoolms.backups.key');
        $key = base64_decode(str_starts_with($value, 'base64:') ? substr($value, 7) : $value, true);

        if ($key === false || strlen($key) !== 32) {
            throw new RuntimeException('SCHOOLMS_BACKUP_KEY is missing or wrong. Make one with: php artisan backup:key');
        }

        return new self($key);
    }

    public function encrypt(string $from, string $to): void
    {
        [$in, $out] = $this->open($from, $to);

        try {
            $id = random_bytes(8);
            fwrite($out, self::MAGIC.$id);
            $number = 0;
            $piece = $this->read($in);

            do {
                $next = feof($in) ? '' : $this->read($in);
                $last = $next === '';
                $tag = '';
                $data = openssl_encrypt($piece, self::CIPHER, $this->key, OPENSSL_RAW_DATA, $this->nonce($id, $number), $tag, $this->aad($number, $last), 16);

                if ($data === false) {
                    throw new RuntimeException('Encryption failed.');
                }

                fwrite($out, pack('N', strlen($data)).$tag.$data);
                $piece = $next;
                $number++;
            } while (! $last);
        } finally {
            fclose($in);
            fclose($out);
        }
    }

    public function decrypt(string $from, string $to): void
    {
        [$in, $out] = $this->open($from, $to);

        try {
            $head = (string) fread($in, 13);

            if (strlen($head) !== 13 || ! str_starts_with($head, self::MAGIC)) {
                throw new RuntimeException('This is not a SchoolMS backup file.');
            }

            $id = substr($head, 5, 8);
            $number = 0;

            while (true) {
                $length = (string) fread($in, 4);

                if ($length === '') {
                    throw new RuntimeException('The backup file is cut off (the last piece is missing).');
                }

                $size = unpack('N', str_pad($length, 4, "\0"));
                $size = is_array($size) ? (int) $size[1] : -1;
                $tag = (string) fread($in, 16);
                $data = $size > 0 ? $this->readExactly($in, $size) : '';

                if (strlen($length) !== 4 || strlen($tag) !== 16 || $size < 0 || $size > self::PIECE || strlen($data) !== $size) {
                    throw new RuntimeException('The backup file is damaged.');
                }

                $last = $this->peekEnd($in);
                $plain = openssl_decrypt($data, self::CIPHER, $this->key, OPENSSL_RAW_DATA, $this->nonce($id, $number), $tag, $this->aad($number, $last));

                if ($plain === false) {
                    throw new RuntimeException('The backup cannot be opened: wrong key, or the file was changed.');
                }

                fwrite($out, $plain);
                $number++;

                if ($last) {
                    return;
                }
            }
        } catch (\Throwable $e) {
            fclose($out);
            @unlink($to);
            $out = null;

            throw $e;
        } finally {
            fclose($in);

            if (is_resource($out)) {
                fclose($out);
            }
        }
    }

    /**
     * @return array{resource, resource}
     */
    private function open(string $from, string $to): array
    {
        $in = @fopen($from, 'rb');

        if ($in === false) {
            throw new RuntimeException("Cannot read [$from].");
        }

        $out = @fopen($to, 'wb');

        if ($out === false) {
            fclose($in);

            throw new RuntimeException("Cannot write [$to].");
        }

        @chmod($to, 0600);

        return [$in, $out];
    }

    /** @param resource $in */
    private function read($in): string
    {
        return $this->readExactly($in, self::PIECE);
    }

    /** @param resource $in */
    private function readExactly($in, int $size): string
    {
        $data = '';

        while (($left = $size - strlen($data)) > 0 && ! feof($in)) {
            $chunk = fread($in, $left);

            if ($chunk === false || $chunk === '') {
                break;
            }

            $data .= $chunk;
        }

        return $data;
    }

    /**
     * True when nothing follows (the piece just read was the last one).
     *
     * @param  resource  $in
     */
    private function peekEnd($in): bool
    {
        if (fread($in, 1) === '') {
            return true;
        }

        fseek($in, -1, SEEK_CUR);

        return false;
    }

    private function nonce(string $id, int $number): string
    {
        return $id.pack('N', $number);
    }

    private function aad(int $number, bool $last): string
    {
        return self::MAGIC.pack('N', $number).($last ? "\x01" : "\x00");
    }
}
