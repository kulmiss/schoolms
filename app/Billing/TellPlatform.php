<?php

declare(strict_types=1);

namespace App\Billing;

use App\Billing\Mail\PlatformAlertMail;
use App\Models\User;
use App\Platform\PlatformRole;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use RuntimeException;

/**
 * Tells SchoolMS staff about something to act on (brief: upgrade request → Super Admin +
 * Telegram). Email to the platform owner and billing helpers; Telegram when it is set up.
 */
final class TellPlatform implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public int $backoff = 120;

    public const EMAIL = 'email';

    public const TELEGRAM = 'telegram';

    /**
     * @param  self::EMAIL|self::TELEGRAM  $channel  one job per channel, so a retry never sends twice on the other
     * @param  bool  $ownerOnly  true: only the platform owner gets the email (operations), not the billing helpers
     */
    public function __construct(public readonly string $channel, public readonly string $subject, public readonly string $text, public readonly bool $ownerOnly = false) {}

    /** Queues the email, and the Telegram message when Telegram is set up. */
    public static function send(string $subject, string $text, bool $ownerOnly = false): void
    {
        self::dispatch(self::EMAIL, $subject, $text, $ownerOnly)->afterCommit();

        if (self::telegramReady()) {
            self::dispatch(self::TELEGRAM, $subject, $text, $ownerOnly)->afterCommit();
        }
    }

    public function handle(): void
    {
        if ((bool) config('schoolms.notifications.fake')) {
            return;
        }

        if ($this->channel === self::TELEGRAM) {
            $this->telegram();

            return;
        }

        $roles = $this->ownerOnly ? [PlatformRole::Owner->value] : [PlatformRole::Owner->value, PlatformRole::Billing->value];
        $emails = User::query()->whereIn('platform_role', $roles)
            ->whereNotNull('email')->orderBy('id')->pluck('email')->all();

        foreach ($emails as $email) {
            Mail::to((string) $email)->send(new PlatformAlertMail($this->subject, $this->text));
        }
    }

    public static function telegramReady(): bool
    {
        return (string) config('schoolms.platform_alerts.telegram_bot_token') !== ''
            && (string) config('schoolms.platform_alerts.telegram_chat_id') !== '';
    }

    private function telegram(): void
    {
        if (! self::telegramReady()) {
            return;
        }

        $token = (string) config('schoolms.platform_alerts.telegram_bot_token');

        try {
            $response = Http::timeout(10)->asForm()
                ->post('https://api.telegram.org/bot'.$token.'/sendMessage', [
                    'chat_id' => (string) config('schoolms.platform_alerts.telegram_chat_id'),
                    'text' => $this->subject."\n\n".$this->text,
                ]);
        } catch (ConnectionException) {
            // The error text holds the address, and the address holds the bot token: never log it.
            throw new RuntimeException('Telegram could not be reached.');
        }

        if ($response->failed()) {
            throw new RuntimeException('Telegram refused the message (HTTP '.$response->status().').');
        }
    }
}
