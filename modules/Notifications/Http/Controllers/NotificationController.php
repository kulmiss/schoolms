<?php

declare(strict_types=1);

namespace Modules\Notifications\Http\Controllers;

use App\Access\Access;
use App\Http\Controllers\Controller;
use App\Models\MembershipRole;
use App\Models\Role;
use App\Notify\Channel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Notifications\Models\PushSubscription;
use Modules\Notifications\Models\UserNotification;
use Modules\Notifications\Preferences;

/** A person's own notifications (the bell), their choices, and their devices for push. */
final class NotificationController extends Controller
{
    private const PER_PAGE = 30;

    public function __construct(
        private readonly Preferences $preferences,
        private readonly Access $access,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $user = $this->currentUser($request);
        $page = (int) ($request->validate(['page' => ['nullable', 'integer', 'min:1', 'max:10000']])['page'] ?? 1);
        $mine = UserNotification::query()->where('user_id', $user->id);
        $items = (clone $mine)->orderByDesc('id')->forPage($page, self::PER_PAGE)->get();

        return response()->json([
            'unread' => (clone $mine)->whereNull('read_at')->count(),
            'page' => $page,
            'more' => (clone $mine)->count() > $page * self::PER_PAGE,
            'data' => $items->map(fn (UserNotification $n): array => ['id' => $n->ulid, 'type' => $n->type, 'title' => $n->title, 'body' => $n->body,
                'url' => $n->url, 'read' => $n->read_at !== null, 'at' => $n->created_at?->toIso8601String()])->values()->all(),
        ]);
    }

    /** Light: the header asks this every minute. */
    public function unread(Request $request): JsonResponse
    {
        return response()->json(['unread' => UserNotification::query()->where('user_id', $this->currentUser($request)->id)->whereNull('read_at')->count()]);
    }

    public function read(Request $request, UserNotification $notification): JsonResponse
    {
        $notification->user_id === $this->currentUser($request)->id || abort(404);
        $notification->read_at ?? $notification->update(['read_at' => now()]);

        return response()->json(['ok' => true]);
    }

    public function readAll(Request $request): JsonResponse
    {
        UserNotification::query()->where('user_id', $this->currentUser($request)->id)->whereNull('read_at')->update(['read_at' => now()]);

        return response()->json(['ok' => true]);
    }

    public function preferences(Request $request): JsonResponse
    {
        $user = $this->currentUser($request);

        return response()->json([
            'school_channels' => $this->preferences->schoolChannels(),
            'push_key' => (string) config('services.webpush.public_key'),
            'data' => array_map(fn (array $row): array => ['type' => $row['type']->key, 'label' => $row['type']->label, 'channels' => $row['channels']],
                $this->preferences->table($user->id, $this->audiences($request))),
        ]);
    }

    public function setPreference(Request $request): JsonResponse
    {
        $data = $request->validate(['type' => ['required', 'string', 'max:60'], 'channel' => ['required', Rule::in(Channel::ALL)],
            'enabled' => ['required', 'boolean']]);
        $user = $this->currentUser($request);
        $known = array_column(array_map(fn (array $r): array => ['key' => $r['type']->key], $this->preferences->table($user->id, $this->audiences($request))), 'key');
        in_array($data['type'], $known, true) || abort(422, __('This kind of notification is not for you.'));

        try {
            $this->preferences->set($user->id, (string) $data['type'], (string) $data['channel'], (bool) $data['enabled']);
        } catch (\InvalidArgumentException $e) {
            abort(422, $e->getMessage());
        }

        return response()->json(['ok' => true]);
    }

    /** This browser or phone may show push (the person said yes in the browser). */
    public function subscribe(Request $request): JsonResponse
    {
        $data = $request->validate(['endpoint' => ['required', 'string', 'url', 'starts_with:https://', 'max:1000'],
            'keys.p256dh' => ['required', 'string', 'max:255'], 'keys.auth' => ['required', 'string', 'max:255']]);
        $user = $this->currentUser($request);
        $hash = hash('sha256', (string) $data['endpoint']);

        PushSubscription::query()->updateOrCreate(['endpoint_hash' => $hash], ['user_id' => $user->id, 'endpoint' => $data['endpoint'],
            'public_key' => $data['keys']['p256dh'], 'auth_token' => $data['keys']['auth'],
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 255)]);

        return response()->json(['ok' => true], 201);
    }

    public function unsubscribe(Request $request): JsonResponse
    {
        $data = $request->validate(['endpoint' => ['required', 'string', 'max:1000']]);
        PushSubscription::query()->where('user_id', $this->currentUser($request)->id)->where('endpoint_hash', hash('sha256', (string) $data['endpoint']))->delete();

        return response()->json(['ok' => true]);
    }

    /**
     * Who the person is in this school, for the kinds they may get: parent, student and/or staff.
     *
     * @return list<string>
     */
    private function audiences(Request $request): array
    {
        $membership = $this->access->membership($this->currentUser($request)) ?? abort(403);
        $keys = Role::query()->whereIn('id', MembershipRole::query()->where('membership_id', $membership->id)->select('role_id'))->pluck('key')->all();
        $audiences = [];

        foreach ($keys as $key) {
            $audiences[] = match ($key) {
                'parent' => 'parent',
                'student' => 'student',
                default => 'staff',
            };
        }

        return array_values(array_unique($audiences === [] ? ['staff'] : $audiences));
    }
}
