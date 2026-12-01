<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\School;

use App\Access\Access;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\RecycleBin\RecyclableModel;
use App\RecycleBin\RecycleBin;
use App\RecycleBin\RecycleType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Archived things from the last 30 days: list, restore, delete forever (owner only).
 */
final class RecycleBinController extends Controller
{
    private const PAGE = 50;

    /** The exact word the owner must type to delete forever. */
    public const CONFIRM_WORD = 'CONFIRM';

    public function __construct(
        private readonly RecycleBin $bin,
        private readonly Access $access,
    ) {}

    /** The kinds this person may see, with how many items each holds. */
    public function types(Request $request): JsonResponse
    {
        $user = $this->currentUser($request);

        $types = [];

        foreach ($this->visibleTypes($user) as $type) {
            $types[] = [
                'key' => $type->key,
                'label' => __($type->label),
                'count' => $this->trashed($type)->count(),
            ];
        }

        return response()->json(['data' => $types, 'keep_days' => RecycleBin::KEEP_DAYS]);
    }

    public function index(Request $request, string $type): JsonResponse
    {
        $user = $this->currentUser($request);
        $recycle = $this->visibleType($user, $type);
        $isOwner = $this->access->isOwner($user);
        $canRestore = $this->canRestore($user, $recycle);

        $page = $this->trashed($recycle)
            ->with('deletedBy:id,name')
            ->orderByDesc('deleted_at')
            ->orderByDesc('id')
            ->paginate(self::PAGE);

        return response()->json([
            'data' => $page->getCollection()->map(function (Model&RecyclableModel $item) use ($recycle, $isOwner, $canRestore): array {
                /** @var Carbon $deletedAt */
                $deletedAt = $item->getAttribute('deleted_at');
                $by = $item->getRelation('deletedBy');

                return [
                    'id' => (string) $item->getAttribute('ulid'),
                    'type' => $recycle->key,
                    'label' => $this->label($item),
                    'deleted_at' => $deletedAt->toIso8601ZuluString(),
                    'deleted_by' => $by instanceof User ? $by->name : null,
                    'purge_on' => $recycle->protected ? null : $deletedAt->copy()->addDays(RecycleBin::KEEP_DAYS)->toIso8601ZuluString(),
                    'can_restore' => $canRestore,
                    'can_delete_forever' => $isOwner && ! $recycle->protected,
                ];
            })->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function restore(Request $request, string $type, string $id): JsonResponse
    {
        $user = $this->currentUser($request);
        $recycle = $this->visibleType($user, $type);

        if (! $this->canRestore($user, $recycle)) {
            abort(403);
        }

        $item = $this->find($recycle, $id);

        if ($recycle->beforeRestore !== null) {
            ($recycle->beforeRestore)($item, $user);
        }

        DB::transaction(fn () => $item->restore());

        return response()->json(['ok' => true]);
    }

    public function destroy(Request $request, string $type, string $id): JsonResponse
    {
        $user = $this->currentUser($request);
        $recycle = $this->visibleType($user, $type);

        if (! $this->access->isOwner($user)) {
            abort(403, __('Only the owner can delete forever.'));
        }

        if ($recycle->protected) {
            abort(403, __('This kind of record is kept forever and cannot be deleted.'));
        }

        $request->validate([
            'confirm' => ['required', 'string', 'in:'.self::CONFIRM_WORD],
        ], [
            'confirm.in' => __('Type :word to delete forever.', ['word' => self::CONFIRM_WORD]),
        ]);

        $item = $this->find($recycle, $id);

        DB::transaction(fn () => $item->forceDelete());

        return response()->json(['ok' => true]);
    }

    /**
     * @return list<RecycleType>
     */
    private function visibleTypes(User $user): array
    {
        return array_values(array_filter(
            $this->bin->all(),
            fn (RecycleType $t): bool => $t->listed && ($t->viewPermission === null || $this->access->can($user, $t->viewPermission)),
        ));
    }

    private function visibleType(User $user, string $key): RecycleType
    {
        foreach ($this->visibleTypes($user) as $type) {
            if ($type->key === $key) {
                return $type;
            }
        }

        abort(404);
    }

    private function canRestore(User $user, RecycleType $type): bool
    {
        return $this->access->can($user, 'recycle.restore') && $this->access->can($user, $type->managePermission);
    }

    /**
     * Archived rows still inside the keep window, in the current school.
     *
     * @return Builder<Model&RecyclableModel>
     */
    private function trashed(RecycleType $type): Builder
    {
        /** @var Builder<Model&RecyclableModel> $query */
        $query = $type->model::query()->withoutGlobalScope(SoftDeletingScope::class)->whereNotNull('deleted_at');

        return $type->protected ? $query : $query->where('deleted_at', '>', RecycleBin::purgeBefore());
    }

    private function find(RecycleType $type, string $id): Model&RecyclableModel
    {
        return $this->trashed($type)->where('ulid', $id)->firstOr(fn () => abort(404));
    }

    private function label(Model&RecyclableModel $item): string
    {
        $label = $item->activityLabel();

        if ($label === null || $label === '') {
            return (string) $item->getAttribute('ulid');
        }

        return str_starts_with($label, 'roles.') ? __($label) : $label;
    }
}
