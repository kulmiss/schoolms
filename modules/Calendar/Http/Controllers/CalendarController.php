<?php

declare(strict_types=1);

namespace Modules\Calendar\Http\Controllers;

use App\Access\Access;
use App\Access\DefaultRoles;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Calendar\Models\Event;
use Modules\Calendar\Models\Holiday;

/**
 * Holidays and events. Parents and students see only events meant for them.
 */
final class CalendarController extends Controller
{
    /** Longest range one request may ask for (a bit over a year). */
    private const MAX_RANGE_DAYS = 400;

    public function __construct(private readonly Access $access) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        if (CarbonImmutable::parse($data['from'])->diffInDays(CarbonImmutable::parse($data['to'])) > self::MAX_RANGE_DAYS) {
            throw ValidationException::withMessages(['to' => __('Ask for at most :days days at once.', ['days' => (string) self::MAX_RANGE_DAYS])]);
        }

        $holidays = Holiday::query()->with('branch')
            ->where('starts_on', '<=', $data['to'])->where('ends_on', '>=', $data['from'])
            ->orderBy('starts_on')->get();

        $events = Event::query()->with('branch')
            ->whereIn('audience', $this->audiencesFor($request))
            ->where('starts_on', '<=', $data['to'])->where('ends_on', '>=', $data['from'])
            ->orderBy('starts_on')->orderBy('starts_at')->get();

        return response()->json([
            'holidays' => $holidays->map($this->presentHoliday(...))->values(),
            'events' => $events->map($this->presentEvent(...))->values(),
        ]);
    }

    public function storeHoliday(Request $request): JsonResponse
    {
        $holiday = Holiday::query()->create($this->validatedHoliday($request));

        return response()->json($this->presentHoliday($holiday->load('branch')), 201);
    }

    public function updateHoliday(Request $request, Holiday $holiday): JsonResponse
    {
        $holiday->update($this->validatedHoliday($request));

        return response()->json($this->presentHoliday($holiday->refresh()->load('branch')));
    }

    public function destroyHoliday(Holiday $holiday): JsonResponse
    {
        $holiday->delete();

        return response()->json(['ok' => true]);
    }

    public function storeEvent(Request $request): JsonResponse
    {
        $event = Event::query()->create($this->validatedEvent($request));

        return response()->json($this->presentEvent($event->load('branch')), 201);
    }

    public function updateEvent(Request $request, Event $event): JsonResponse
    {
        $event->update($this->validatedEvent($request));

        return response()->json($this->presentEvent($event->refresh()->load('branch')));
    }

    public function destroyEvent(Event $event): JsonResponse
    {
        $event->delete();

        return response()->json(['ok' => true]);
    }

    /**
     * @return list<string>
     */
    private function audiencesFor(Request $request): array
    {
        $user = $this->currentUser($request);

        if ($this->access->isStaff($user)) {
            return Event::AUDIENCES;
        }

        $roles = $this->access->roleKeys($user);
        $audiences = ['everyone'];

        if (in_array(DefaultRoles::PARENT, $roles, true)) {
            $audiences[] = 'parents';
        }

        if (in_array(DefaultRoles::STUDENT, $roles, true)) {
            $audiences[] = 'students';
        }

        return $audiences;
    }

    private function branchId(?string $ulid): ?int
    {
        if ($ulid === null) {
            return null;
        }

        $id = Branch::query()->where('ulid', $ulid)->value('id');

        if ($id === null) {
            throw ValidationException::withMessages(['branch' => __('Unknown branch.')]);
        }

        return (int) $id;
    }

    /**
     * @return array{name: string, starts_on: string, ends_on: string, branch_id: int|null}
     */
    private function validatedHoliday(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'branch' => ['nullable', 'string'],
        ]);

        if (CarbonImmutable::parse($data['starts_on'])->diffInDays(CarbonImmutable::parse($data['ends_on'])) > 120) {
            throw ValidationException::withMessages(['ends_on' => __('A holiday can be at most 120 days long.')]);
        }

        return [
            'name' => trim($data['name']),
            'starts_on' => $data['starts_on'],
            'ends_on' => $data['ends_on'],
            'branch_id' => $this->branchId($data['branch'] ?? null),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedEvent(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'starts_at' => ['nullable', 'date_format:H:i', 'required_with:ends_at'],
            'ends_at' => ['nullable', 'date_format:H:i', 'required_with:starts_at'],
            'audience' => ['required', Rule::in(Event::AUDIENCES)],
            'branch' => ['nullable', 'string'],
        ]);

        if (CarbonImmutable::parse($data['starts_on'])->diffInDays(CarbonImmutable::parse($data['ends_on'])) > 60) {
            throw ValidationException::withMessages(['ends_on' => __('An event can be at most 60 days long.')]);
        }

        // On a one-day event the end time must be after the start time.
        if (isset($data['starts_at'], $data['ends_at']) && $data['starts_on'] === $data['ends_on'] && $data['ends_at'] <= $data['starts_at']) {
            throw ValidationException::withMessages(['ends_at' => __('The end time must be after the start time.')]);
        }

        return [
            'title' => trim($data['title']),
            'description' => isset($data['description']) ? trim($data['description']) : null,
            'starts_on' => $data['starts_on'],
            'ends_on' => $data['ends_on'],
            'starts_at' => $data['starts_at'] ?? null,
            'ends_at' => $data['ends_at'] ?? null,
            'audience' => $data['audience'],
            'branch_id' => $this->branchId($data['branch'] ?? null),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function presentHoliday(Holiday $h): array
    {
        return [
            'id' => $h->ulid,
            'name' => $h->name,
            'starts_on' => $h->starts_on->toDateString(),
            'ends_on' => $h->ends_on->toDateString(),
            'branch' => $h->branch === null ? null : ['id' => $h->branch->ulid, 'name' => $h->branch->name],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function presentEvent(Event $e): array
    {
        return [
            'id' => $e->ulid,
            'title' => $e->title,
            'description' => $e->description,
            'starts_on' => $e->starts_on->toDateString(),
            'ends_on' => $e->ends_on->toDateString(),
            'starts_at' => $e->starts_at,
            'ends_at' => $e->ends_at,
            'audience' => $e->audience,
            'branch' => $e->branch === null ? null : ['id' => $e->branch->ulid, 'name' => $e->branch->name],
        ];
    }
}
