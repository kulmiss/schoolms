<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Platform;

use App\Models\WhatsNewPost;
use App\Platform\PlatformAudit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** "What's new" posts (brief): written here, shown in every school's app. */
final class WhatsNewController extends PlatformController
{
    public function __construct(private readonly PlatformAudit $audit) {}

    public function index(): JsonResponse
    {
        return response()->json(['data' => WhatsNewPost::query()->orderByRaw('published_at IS NULL DESC')->orderByDesc('published_at')->orderByDesc('id')
            ->limit(200)->get()->map(fn (WhatsNewPost $p): array => self::row($p))->values()]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);

        $post = DB::transaction(function () use ($request, $data): WhatsNewPost {
            $post = WhatsNewPost::query()->create([
                'title' => $data['title'],
                'body' => $data['body'],
                'audience' => $data['audience'],
                'published_at' => $data['publish'] ? now() : null,
                'created_by' => $this->staff($request)->id,
            ]);
            $this->audit->record('whats_new.created', null, ['type' => 'post', 'id' => $post->ulid, 'label' => $post->title], [
                'published' => ['new' => $data['publish']],
            ]);

            return $post;
        });

        return response()->json(self::row($post), 201);
    }

    public function update(Request $request, WhatsNewPost $post): JsonResponse
    {
        $data = $this->validated($request);

        DB::transaction(function () use ($post, $data): void {
            $wasPublished = $post->published_at !== null;
            $post->fill(['title' => $data['title'], 'body' => $data['body'], 'audience' => $data['audience']]);

            // Publishing keeps the first date, so an edit never shows a post as new again.
            if ($data['publish'] && ! $wasPublished) {
                $post->published_at = now();
            } elseif (! $data['publish']) {
                $post->published_at = null;
            }

            $post->save();
            $this->audit->record('whats_new.changed', null, ['type' => 'post', 'id' => $post->ulid, 'label' => $post->title], [
                'published' => ['old' => $wasPublished, 'new' => $data['publish']],
            ]);
        });

        return response()->json(self::row($post->refresh()));
    }

    public function destroy(WhatsNewPost $post): JsonResponse
    {
        DB::transaction(function () use ($post): void {
            $this->audit->record('whats_new.deleted', null, ['type' => 'post', 'id' => $post->ulid, 'label' => $post->title]);
            $post->delete();
        });

        return response()->json(['ok' => true]);
    }

    /**
     * @return array<string, mixed>
     */
    public static function row(WhatsNewPost $p): array
    {
        return [
            'id' => $p->ulid,
            'title' => $p->title,
            'body' => $p->body,
            'audience' => $p->audience,
            'published_at' => $p->published_at?->toIso8601ZuluString(),
        ];
    }

    /**
     * @return array{title: string, body: string, audience: string, publish: bool}
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'min:3', 'max:150'],
            'body' => ['required', 'string', 'min:3', 'max:5000'],
            'audience' => ['required', Rule::in(WhatsNewPost::AUDIENCES)],
            'publish' => ['required', 'boolean'],
        ]);

        return ['title' => trim($data['title']), 'body' => trim($data['body']), 'audience' => $data['audience'], 'publish' => (bool) $data['publish']];
    }
}
