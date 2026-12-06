<?php

declare(strict_types=1);

namespace Tests\Feature\Operations;

use App\Backups\BackupCipher;
use RuntimeException;
use Tests\TestCase;

final class BackupCipherTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/cipher-'.uniqid();
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir.'/*') ?: []);
        rmdir($this->dir);
        parent::tearDown();
    }

    public function test_files_of_any_size_come_back_exactly(): void
    {
        $cipher = new BackupCipher(random_bytes(32));

        foreach ([0, 1, 1_048_575, 1_048_576, 1_048_577, 2_621_440] as $size) {
            $plain = $size === 0 ? '' : random_bytes($size);
            file_put_contents($this->dir.'/in', $plain);
            $cipher->encrypt($this->dir.'/in', $this->dir.'/enc');
            $cipher->decrypt($this->dir.'/enc', $this->dir.'/out');

            $this->assertSame(hash('sha256', $plain), hash_file('sha256', $this->dir.'/out'), "size $size");
            $this->assertStringStartsWith('SMSB1', (string) file_get_contents($this->dir.'/enc'));
        }
    }

    public function test_the_text_is_not_readable_in_the_file(): void
    {
        file_put_contents($this->dir.'/in', str_repeat('CREATE TABLE students; Amina Yusuf medical note ', 1000));
        (new BackupCipher(random_bytes(32)))->encrypt($this->dir.'/in', $this->dir.'/enc');

        $this->assertStringNotContainsString('Amina', (string) file_get_contents($this->dir.'/enc'));
    }

    public function test_a_wrong_key_a_changed_byte_a_cut_or_reordered_file_never_opens(): void
    {
        $key = random_bytes(32);
        file_put_contents($this->dir.'/in', random_bytes(2_500_000));
        (new BackupCipher($key))->encrypt($this->dir.'/in', $this->dir.'/enc');
        $good = (string) file_get_contents($this->dir.'/enc');
        $piece = 4 + 16 + 1_048_576;

        $cases = [
            'wrong key' => [random_bytes(32), $good],
            'changed byte' => [$key, substr_replace($good, chr(ord($good[5000]) ^ 1), 5000, 1)],
            'last piece cut off' => [$key, substr($good, 0, 13 + 2 * $piece)],
            'end cut' => [$key, substr($good, 0, -10)],
            'pieces swapped' => [$key, substr($good, 0, 13).substr($good, 13 + $piece, $piece).substr($good, 13, $piece).substr($good, 13 + 2 * $piece)],
            'not a backup' => [$key, 'hello world, this is not a backup file at all'],
        ];

        foreach ($cases as $name => [$withKey, $bytes]) {
            file_put_contents($this->dir.'/bad', $bytes);

            try {
                (new BackupCipher($withKey))->decrypt($this->dir.'/bad', $this->dir.'/out');
                $this->fail("Should not open: $name");
            } catch (RuntimeException) {
                $this->assertFileDoesNotExist($this->dir.'/out', "No half-opened file is left: $name");
            }
        }
    }

    public function test_the_key_must_be_32_bytes_and_comes_from_the_settings(): void
    {
        config(['schoolms.backups.key' => '']);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('backup:key');
        BackupCipher::fromConfig();
    }

    public function test_a_base64_key_from_the_settings_works(): void
    {
        config(['schoolms.backups.key' => 'base64:'.base64_encode(str_repeat('k', 32))]);
        file_put_contents($this->dir.'/in', 'x');
        BackupCipher::fromConfig()->encrypt($this->dir.'/in', $this->dir.'/enc');
        (new BackupCipher(str_repeat('k', 32)))->decrypt($this->dir.'/enc', $this->dir.'/out');

        $this->assertSame('x', file_get_contents($this->dir.'/out'));
    }
}
