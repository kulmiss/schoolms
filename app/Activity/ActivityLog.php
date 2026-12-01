<?php

declare(strict_types=1);

namespace App\Activity;

use App\Models\ActivityEntry;
use App\Models\School;
use App\Models\User;
use App\Tenancy\CurrentSchool;
use Closure;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Writes the school activity log. Use record() for explicit events; models with
 * RecordsActivity log their own create / update / archive / restore / delete.
 */
final class ActivityLog
{
    private int $mutedDepth = 0;

    /** @var list<int> Who is acting, when it is not (yet) the signed-in person. */
    private array $actors = [];

    public function __construct(private readonly CurrentSchool $context) {}

    /**
     * @param  array<string, mixed>  $changes
     * @param  array{type: string, id: string|null, label: string|null}|null  $subject
     */
    public function record(string $action, ?array $subject = null, array $changes = [], ?School $school = null): ?ActivityEntry
    {
        if ($this->isMuted()) {
            return null;
        }

        $write = fn (): ActivityEntry => DB::transaction(fn (): ActivityEntry => ActivityEntry::query()->create([
            'actor_user_id' => $this->actorId(),
            'action' => $action,
            'subject_type' => $subject['type'] ?? null,
            'subject_id' => $subject['id'] ?? null,
            'subject_label' => isset($subject['label']) ? mb_substr($subject['label'], 0, 255) : null,
            'changes' => $changes,
            'ip' => $this->ip(),
        ]));

        if ($school !== null && $this->context->id() !== $school->id) {
            return $this->context->runAs($school, $write);
        }

        return $write();
    }

    /**
     * Runs code without writing activity rows (for example installing a new school's prebuilt roles,
     * which is covered by the single "school created" row).
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function quietly(Closure $callback): mixed
    {
        $this->mutedDepth++;

        try {
            return $callback();
        } finally {
            $this->mutedDepth--;
        }
    }

    /**
     * Records rows as done by this person. For flows where they are not signed in yet,
     * such as signing up a new school or accepting an invitation.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function as(User $actor, Closure $callback): mixed
    {
        $this->actors[] = $actor->id;

        try {
            return $callback();
        } finally {
            array_pop($this->actors);
        }
    }

    private function actorId(): ?int
    {
        $override = end($this->actors);

        if ($override !== false) {
            return $override;
        }

        $id = Auth::id();

        return $id === null ? null : (int) $id;
    }

    public function isMuted(): bool
    {
        return $this->mutedDepth > 0;
    }

    /** Only real web requests have an address; console jobs have none. */
    private function ip(): ?string
    {
        // Read the request at call time: this service can outlive one request in tests and workers.
        $request = request();

        return $request->route() !== null ? $request->ip() : null;
    }
}
