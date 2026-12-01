<?php

declare(strict_types=1);

namespace App\RecycleBin;

use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * One kind of thing that can sit in the recycle bin (for example branches).
 */
final readonly class RecycleType
{
    /** @var class-string<Model&RecyclableModel> */
    public string $model;

    /**
     * @param  string  $key  short name used in URLs, for example "branch"
     * @param  string  $model  a model class that implements RecyclableModel
     * @param  string  $label  translation key of the type name, for example "recycle.types.branch"
     * @param  string  $managePermission  needed (with recycle.restore) to restore this type
     * @param  string|null  $viewPermission  needed (with recycle.view) to see this type; null = none extra
     * @param  bool  $listed  false = never shown, only purged (for example cancelled invitations)
     * @param  bool  $protected  true = never purged and never deleted forever (money, published marks)
     * @param  (Closure(Model&RecyclableModel, User): void)|null  $beforeRestore  may abort (for example a plan limit)
     */
    public function __construct(
        public string $key,
        string $model,
        public string $label,
        public string $managePermission,
        public ?string $viewPermission = null,
        public bool $listed = true,
        public bool $protected = false,
        public ?Closure $beforeRestore = null,
    ) {
        if (! is_subclass_of($model, Model::class) || ! is_subclass_of($model, RecyclableModel::class)) {
            throw new LogicException("[$model] must be a model that implements RecyclableModel.");
        }

        $this->model = $model;
    }
}
