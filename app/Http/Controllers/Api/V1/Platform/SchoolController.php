<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Platform;

use App\Features\Features;
use App\Features\SwitchScope;
use App\Models\Branch;
use App\Models\Membership;
use App\Models\Plan;
use App\Models\School;
use App\Modules\ModuleRegistry;
use App\Platform\PlatformAudit;
use App\Platform\SchoolRetention;
use App\Tenancy\CurrentSchool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Super Admin: all schools. Reading school data here bypasses the school scope on purpose,
 * and only for counts and the school row itself (no people's details).
 */
final class SchoolController extends PlatformController
{
    /** Status values Super Admin may set here. "closed" is final (D170: its data is deleted later). */
    private const STATUSES = [School::STATUS_ACTIVE, School::STATUS_READ_ONLY, School::STATUS_SUSPENDED, School::STATUS_CLOSED];

    public function __construct(
        private readonly CurrentSchool $context,
        private readonly PlatformAudit $audit,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(self::STATUSES)],
            'plan' => ['nullable', 'string', 'max:32'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $search = trim((string) ($data['search'] ?? ''));
        $like = '%'.addcslashes($search, '%_\\').'%';

        $page = School::query()
            ->with(['plan:id,key,name', 'owner:id,name,email'])
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('name', 'like', $like)
                ->orWhere('code', 'like', $like)
                ->orWhereHas('owner', fn ($o) => $o->where('email', 'like', $like)->orWhere('name', 'like', $like))))
            ->when(isset($data['status']), fn ($q) => $q->where('status', $data['status']))
            ->when(isset($data['plan']), fn ($q) => $q->whereHas('plan', fn ($p) => $p->where('key', $data['plan'])))
            ->orderByDesc('id')
            ->paginate(25);

        $ids = $page->getCollection()->pluck('id')->all();
        $people = $this->context->bypass(fn (): array => Membership::query()
            ->whereIn('school_id', $ids)
            ->where('status', Membership::STATUS_ACTIVE)
            ->selectRaw('school_id, count(*) as total')
            ->groupBy('school_id')
            ->pluck('total', 'school_id')
            ->all());

        return response()->json([
            'data' => $page->getCollection()->map(fn (School $s): array => $this->summary($s) + [
                'people' => (int) ($people[$s->id] ?? 0),
            ])->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function show(School $school, Features $features, ModuleRegistry $modules): JsonResponse
    {
        [$people, $branches] = $this->context->runAs($school, fn (): array => [
            Membership::query()->where('status', Membership::STATUS_ACTIVE)->count(),
            Branch::query()->count(),
        ]);

        $switches = DB::table('feature_switches')
            ->where('scope', SwitchScope::School->value)
            ->where('scope_id', $school->id)
            ->pluck('enabled', 'key')
            ->map(fn (mixed $on): bool => (bool) $on)
            ->all();

        $moduleList = [];

        foreach ($modules->all() as $module) {
            $keys = [$module->key, ...array_map(fn (string $f): string => $module->featureKey($f), array_keys($module->features))];

            foreach ($keys as $key) {
                $moduleList[] = [
                    'key' => $key,
                    'core' => $module->core && $key === $module->key,
                    'module' => $module->name,
                    'enabled' => $features->enabled($key, $school),
                    'school_switch' => $switches[$key] ?? null,
                ];
            }
        }

        return response()->json($this->summary($school) + [
            'people' => $people,
            'branches' => $branches,
            'timezone' => $school->timezone,
            'calendar' => $school->calendar,
            'setup_completed' => $school->setup_completed_at !== null,
            'features' => $moduleList,
            // This school's own maintenance (D171), even when its end time has passed.
            'maintenance' => $school->maintenance_at === null ? null : [
                'message' => (string) $school->maintenance_message,
                'until' => $school->maintenance_until?->toIso8601ZuluString(),
            ],
            // D170: when a closed school's data is deleted for good (null = keep).
            'delete_data_on' => $school->delete_data_on?->toDateString(),
            'data_deleted' => $school->data_deleted_at !== null,
        ]);
    }

    public function update(Request $request, School $school): JsonResponse
    {
        $role = $this->role($request);

        $data = $request->validate([
            'plan' => ['sometimes', 'string', Rule::exists('plans', 'key')],
            'status' => ['sometimes', Rule::in(self::STATUSES)],
            // D170: when closing, keep the data this many days (default 90); null = keep it.
            'keep_days' => ['sometimes', 'nullable', 'integer', 'min:'.SchoolRetention::MIN_DAYS, 'max:3650'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        if (array_key_exists('plan', $data) && ! $role->can('schools.plan')) {
            abort(403);
        }

        if (array_key_exists('status', $data) && ! $role->can('schools.status')) {
            abort(403);
        }

        if ($school->status === School::STATUS_CLOSED) {
            abort(409, __('This school is closed.'));
        }

        DB::transaction(function () use ($school, $data): void {
            $changes = [];

            if (array_key_exists('plan', $data)) {
                $plan = Plan::query()->where('key', $data['plan'])->firstOrFail();
                $old = $school->plan?->key;

                if ($old !== $plan->key) {
                    $school->plan_id = $plan->id;
                    $changes['plan'] = ['old' => $old, 'new' => $plan->key];

                    // A plan set by hand has no end date and no invoice (billing uses "activate").
                    if ($school->plan_ends_on !== null) {
                        $changes['ends_on'] = ['old' => $school->plan_ends_on->toDateString(), 'new' => null];
                    }

                    $school->forceFill(['billing_period' => null, 'plan_ends_on' => null, 'plan_packs' => 0, 'plan_reminded' => null, 'billing_lapsed_at' => null]);
                }
            }

            if (array_key_exists('status', $data) && $school->status !== $data['status']) {
                $changes['status'] = ['old' => $school->status, 'new' => $data['status']];
                $school->status = $data['status'];

                if ($data['status'] === School::STATUS_CLOSED) {
                    $keep = array_key_exists('keep_days', $data) ? $data['keep_days'] : SchoolRetention::DEFAULT_DAYS;
                    $deleteOn = $keep === null ? null : SchoolRetention::today($school)->addDays((int) $keep)->toDateString();
                    $school->forceFill(['delete_data_on' => $deleteOn, 'delete_warning_sent' => false]);
                    $changes['delete_data_on'] = ['new' => $deleteOn];
                }
            }

            if ($changes === []) {
                return;
            }

            $school->save();
            $this->audit->record('school.changed', $school, $this->subject($school), $changes + ['reason' => ['new' => $data['reason']]]);
        });

        return response()->json($this->summary($school->refresh()));
    }

    /** Turns a module or feature ON or OFF for this one school (null = back to the plan default). */
    public function setFeature(Request $request, School $school, Features $features): JsonResponse
    {
        $data = $request->validate([
            'key' => ['required', 'string', 'max:80'],
            'enabled' => ['present', 'nullable', 'boolean'],
        ]);

        $key = (string) $data['key'];
        $this->assertKnownFeature($key);

        $old = DB::table('feature_switches')->where('scope', SwitchScope::School->value)
            ->where('scope_id', $school->id)->where('key', $key)->value('enabled');

        DB::transaction(function () use ($features, $school, $key, $data, $old): void {
            if ($data['enabled'] === null) {
                $features->reset(SwitchScope::School, $school->id, $key);
            } else {
                $features->set(SwitchScope::School, $school->id, $key, (bool) $data['enabled']);
            }

            $this->audit->record('school.feature_switched', $school, ['type' => 'feature', 'id' => $key, 'label' => $key], [
                'enabled' => ['old' => $old === null ? null : (bool) $old, 'new' => $data['enabled']],
            ]);
        });

        return response()->json(['ok' => true, 'enabled' => $features->enabled($key, $school)]);
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(School $school): array
    {
        return [
            'id' => $school->ulid,
            'name' => $school->name,
            'code' => $school->code,
            'country' => $school->country,
            'currency' => $school->currency,
            'status' => $school->status,
            'is_demo' => $school->is_demo,
            'plan' => $school->plan === null ? null : ['key' => $school->plan->key, 'name' => $school->plan->name],
            'plan_ends_on' => $school->plan_ends_on?->toDateString(),
            'owner' => $school->owner === null ? null : ['name' => $school->owner->name, 'email' => $school->owner->email],
            'created_at' => $school->created_at?->toIso8601ZuluString(),
        ];
    }

    /**
     * @return array{type: string, id: string, label: string}
     */
    private function subject(School $school): array
    {
        return ['type' => 'school', 'id' => $school->ulid, 'label' => $school->name];
    }

    private function assertKnownFeature(string $key): void
    {
        $registry = app(ModuleRegistry::class);
        [$module, $feature] = array_pad(explode('.', $key, 2), 2, null);

        if ($module === null || ! $registry->has($module)
            || ($feature !== null && ! array_key_exists($feature, $registry->get($module)->features))) {
            abort(422, __('Unknown module or feature.'));
        }

        if ($feature === null && $registry->get($module)->core) {
            abort(422, __('Core modules are always on.'));
        }
    }
}
