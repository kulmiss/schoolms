<?php

declare(strict_types=1);

namespace Modules\Notifications\Http\Controllers;

use App\Access\Access;
use App\Activity\ActivityLog;
use App\Http\Controllers\Controller;
use App\Settings\SchoolSettings;
use App\Tenancy\CurrentSchool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Notifications\Credits;
use Modules\Notifications\Models\MessageCredit;
use Modules\Notifications\Models\MessageProvider;
use Modules\Notifications\Models\NotificationDelivery;
use Modules\Notifications\Phone;

/**
 * How the school sends notifications: which channels are on, its SMS/WhatsApp credits, and
 * (owner only) its own Twilio account instead of credits (D119).
 */
final class SchoolNotificationController extends Controller
{
    private const CHANNELS = ['push', 'email', 'sms', 'whatsapp'];

    public function __construct(
        private readonly SchoolSettings $settings,
        private readonly Credits $credits,
        private readonly Access $access,
        private readonly ActivityLog $activity,
        private readonly CurrentSchool $context,
    ) {}

    public function show(Request $request): JsonResponse
    {
        $school = $this->context->idOrFail();
        $provider = MessageProvider::query()->first();
        $since = now()->subDays(7);
        $stats = NotificationDelivery::query()->where('created_at', '>=', $since)->selectRaw('channel, status, count(*) as n')
            ->groupBy('channel', 'status')->get();

        return response()->json([
            'channels' => array_combine(self::CHANNELS, array_map(fn (string $c): bool => $this->settings->bool("notifications.$c"), self::CHANNELS)),
            'credits' => $this->credits->balance($school),
            'credit_lines' => MessageCredit::query()->orderByDesc('id')->limit(20)->get()
                ->map(fn (MessageCredit $c): array => ['kind' => $c->kind, 'change' => $c->change, 'note' => $c->note, 'at' => $c->created_at?->toIso8601String()])
                ->values()->all(),
            'provider' => $provider === null ? null : ['account_sid' => $provider->account_sid, 'sms_from' => $provider->sms_from,
                'whatsapp_from' => $provider->whatsapp_from],
            'can_edit_provider' => $this->access->isOwner($this->currentUser($request)),
            'last_week' => $stats->map(fn ($s): array => ['channel' => (string) $s->getAttribute('channel'), 'status' => (string) $s->getAttribute('status'),
                'count' => (int) $s->getAttribute('n')])->values()->all(),
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate(array_combine(self::CHANNELS, array_fill(0, count(self::CHANNELS), ['required', 'boolean'])));
        $before = array_map(fn (string $c): bool => $this->settings->bool("notifications.$c"), self::CHANNELS);
        $this->settings->update(array_combine(array_map(fn (string $c): string => "notifications.$c", self::CHANNELS),
            array_map(fn (string $c): bool => (bool) $data[$c], self::CHANNELS)));
        $changes = [];

        foreach (self::CHANNELS as $i => $c) {
            if ($before[$i] !== (bool) $data[$c]) {
                $changes[$c] = ['old' => $before[$i], 'new' => (bool) $data[$c]];
            }
        }

        if ($changes !== []) {
            $this->activity->record('notifications.channels_saved', ['type' => 'school_settings', 'id' => null, 'label' => (string) __('Notifications')], $changes);
        }

        return $this->show($request);
    }

    /** The school's own Twilio account (owner only: it costs the school money). */
    public function saveProvider(Request $request): JsonResponse
    {
        $this->ownerOnly($request);
        $existing = MessageProvider::query()->first();
        $data = $request->validate([
            'account_sid' => ['required', 'string', 'regex:/^AC[0-9a-f]{32}$/i'],
            // Empty keeps the saved token.
            'auth_token' => [$existing === null ? 'required' : 'nullable', 'string', 'min:16', 'max:64'],
            'sms_from' => ['nullable', 'string', 'max:32'],
            'whatsapp_from' => ['nullable', 'string', 'max:32'],
        ]);
        $numbers = [];

        foreach (['sms_from', 'whatsapp_from'] as $field) {
            $value = isset($data[$field]) && trim((string) $data[$field]) !== '' ? trim((string) $data[$field]) : null;
            $numbers[$field] = $value === null ? null : (Phone::e164($value) ?? abort(422, __('Write the number in international form, like +254712345678.')));
        }

        $numbers['sms_from'] !== null || $numbers['whatsapp_from'] !== null || abort(422, __('Give an SMS number, a WhatsApp number, or both.'));
        $token = isset($data['auth_token']) && $data['auth_token'] !== '' ? (string) $data['auth_token'] : $existing?->auth_token;

        MessageProvider::query()->updateOrCreate([], ['provider' => 'twilio', 'account_sid' => $data['account_sid'], 'auth_token' => $token] + $numbers);
        $this->activity->record('notifications.provider_saved', ['type' => 'school_settings', 'id' => null, 'label' => 'Twilio'],
            ['account' => ['new' => $data['account_sid']], 'sms_from' => ['new' => $numbers['sms_from']], 'whatsapp_from' => ['new' => $numbers['whatsapp_from']]]);

        return $this->show($request);
    }

    public function removeProvider(Request $request): JsonResponse
    {
        $this->ownerOnly($request);
        MessageProvider::query()->delete();
        $this->activity->record('notifications.provider_removed', ['type' => 'school_settings', 'id' => null, 'label' => 'Twilio']);

        return $this->show($request);
    }

    private function ownerOnly(Request $request): void
    {
        $this->access->isOwner($this->currentUser($request)) || abort(403, __('Only the owner sets the school\'s own SMS account.'));
    }
}
