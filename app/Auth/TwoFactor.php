<?php

declare(strict_types=1);

namespace App\Auth;

use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

/**
 * 2-step sign-in with an authenticator app (TOTP) + one-time recovery codes.
 */
final class TwoFactor
{
    public function __construct(private readonly Google2FA $engine) {}

    public function newSecret(): string
    {
        return $this->engine->generateSecretKey(32);
    }

    public function qrSvg(User $user, string $secret): string
    {
        $label = $user->email ?? $user->username ?? $user->phone ?? $user->ulid;
        $url = $this->engine->getQRCodeUrl((string) config('app.name'), $label, $secret);

        return (new Writer(new ImageRenderer(new RendererStyle(192, 1), new SvgImageBackEnd)))->writeString($url);
    }

    /**
     * Checks a 6-digit code. A code can be used only once (replay protection).
     */
    public function verify(User $user, string $code, ?string $secret = null): bool
    {
        $secret ??= $user->two_factor_secret;
        $code = preg_replace('/\s+/', '', $code) ?? '';

        if ($secret === null || preg_match('/^\d{6}$/', $code) !== 1) {
            return false;
        }

        $slot = $this->engine->verifyKeyNewer($secret, $code, $user->two_factor_last_slot, 1);

        if ($slot === false) {
            return false;
        }

        $user->forceFill(['two_factor_last_slot' => $slot === true ? $this->engine->getTimestamp() : $slot])->save();

        return true;
    }

    /**
     * @return list<string> plain codes to show ONCE; only hashes are stored
     */
    public function newRecoveryCodes(User $user): array
    {
        $codes = [];

        for ($i = 0; $i < 8; $i++) {
            $codes[] = Str::upper(Str::random(5).'-'.Str::random(5));
        }

        $user->forceFill(['two_factor_recovery_codes' => array_map(self::hash(...), $codes)])->save();

        return $codes;
    }

    public function useRecoveryCode(User $user, string $code): bool
    {
        $hashes = $user->two_factor_recovery_codes ?? [];
        $hash = self::hash(Str::upper(trim($code)));
        $index = array_search($hash, $hashes, true);

        if ($index === false) {
            return false;
        }

        unset($hashes[$index]);
        $user->forceFill(['two_factor_recovery_codes' => array_values($hashes)])->save();

        return true;
    }

    private static function hash(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }
}
