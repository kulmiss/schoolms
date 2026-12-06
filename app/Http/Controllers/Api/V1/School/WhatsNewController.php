<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\School;

use App\Access\Access;
use App\Http\Controllers\Api\V1\Platform\WhatsNewController as Posts;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\WhatsNewPost;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** "What's new" in the app (brief): the latest posts for this person, and which are new. */
final class WhatsNewController extends Controller
{
    public function __construct(private readonly Access $access) {}

    public function index(Request $request): JsonResponse
    {
        $user = $this->currentUser($request);
        $posts = $this->visible($user)->orderByDesc('published_at')->orderByDesc('id')->limit(20)->get();

        return response()->json([
            'data' => $posts->map(fn (WhatsNewPost $p): array => Posts::row($p) + [
                'new' => $user->whats_new_seen_at === null || $p->published_at?->gt($user->whats_new_seen_at) === true,
            ])->values(),
            'unread' => self::unread($user, $this->access),
        ]);
    }

    /** Marks everything up to now as seen. */
    public function seen(Request $request): JsonResponse
    {
        $this->currentUser($request)->forceFill(['whats_new_seen_at' => now()])->save();

        return response()->json(['unread' => 0]);
    }

    public static function unread(User $user, Access $access): int
    {
        return (new self($access))->visible($user)
            ->when($user->whats_new_seen_at !== null, fn ($q) => $q->where('published_at', '>', $user->whats_new_seen_at))
            ->count();
    }

    /**
     * @return Builder<WhatsNewPost>
     */
    private function visible(User $user): Builder
    {
        $audiences = ['everyone'];

        if ($this->access->isStaff($user)) {
            $audiences[] = 'staff';
        }

        if ($this->access->isOwner($user)) {
            $audiences[] = 'owners';
        }

        return WhatsNewPost::query()->whereNotNull('published_at')->where('published_at', '<=', now())->whereIn('audience', $audiences);
    }
}
