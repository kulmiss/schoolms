<?php

declare(strict_types=1);

namespace App\Models;

use App\Activity\ActivityChain;
use App\Models\Concerns\BelongsToSchool;
use App\Tenancy\AppendOnly;
use App\Tenancy\AppendOnlyBuilder;
use App\Tenancy\AppendOnlyViolation;
use Carbon\CarbonImmutable;
use Database\Factories\ActivityEntryFactory;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * One line of a school's activity log. Rows are only ever added (see AppendOnlyBuilder),
 * and each one is chained to the row before it by a SHA-256 hash.
 *
 * Write rows with App\Activity\ActivityLog::record(), not directly.
 *
 * @property int $id
 * @property int $seq
 * @property int|null $actor_user_id
 * @property string $action
 * @property string|null $subject_type
 * @property string|null $subject_id
 * @property string|null $subject_label
 * @property array<string, mixed> $changes
 * @property string|null $ip
 * @property CarbonImmutable $created_at
 * @property string $prev_hash
 * @property string $hash
 * @property-read User|null $actor
 */
#[UseEloquentBuilder(AppendOnlyBuilder::class)]
class ActivityEntry extends Model implements AppendOnly
{
    /** @use HasFactory<ActivityEntryFactory> */
    use BelongsToSchool, HasFactory;

    public const UPDATED_AT = null;

    protected $table = 'activity_log';

    protected $fillable = ['school_id', 'actor_user_id', 'action', 'subject_type', 'subject_id', 'subject_label', 'changes', 'ip'];

    protected function casts(): array
    {
        return [
            'seq' => 'integer',
            'actor_user_id' => 'integer',
            'changes' => 'array',
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }

    /**
     * Every insert runs in a transaction, so the lock on the chain head is held until the row is saved.
     *
     * @param  array<string, mixed>  $options
     */
    public function save(array $options = []): bool
    {
        if ($this->exists) {
            throw new AppendOnlyViolation($this->getTable());
        }

        return DB::transaction(fn (): bool => parent::save($options));
    }

    /**
     * The one allowed insert: a single row from save(), after the school tag and the hash chain
     * were set by the creating events. The builder itself refuses all inserts.
     *
     * @param  Builder<static>  $query
     * @param  array<string, mixed>  $attributes
     */
    protected function insertAndSetId(Builder $query, $attributes): bool
    {
        $id = $query->toBase()->insertGetId($attributes, $keyName = $this->getKeyName());

        $this->setAttribute($keyName, $id);

        // false = no other columns were read back from the database (Laravel's own meaning).
        return false;
    }

    public function delete(): ?bool
    {
        throw new AppendOnlyViolation($this->getTable());
    }

    protected static function booted(): void
    {
        // Runs after BelongsToSchool has set and checked school_id.
        static::creating(static function (ActivityEntry $entry): void {
            $entry->chain();
        });

        static::updating(static fn () => throw new AppendOnlyViolation('activity_log'));
        static::deleting(static fn () => throw new AppendOnlyViolation('activity_log'));
    }

    /**
     * The fields exactly as stored, in the shape ActivityChain::hash() expects.
     *
     * @return array{school_id: int, seq: int, prev_hash: string, created_at: string, actor_user_id: int|null, action: string, subject_type: string|null, subject_id: string|null, subject_label: string|null, changes: string, ip: string|null}
     */
    public function hashFields(): array
    {
        $raw = $this->getAttributes();
        $actor = $raw['actor_user_id'] ?? null;

        return [
            'school_id' => (int) $raw['school_id'],
            'seq' => (int) $raw['seq'],
            'prev_hash' => (string) $raw['prev_hash'],
            'created_at' => CarbonImmutable::parse((string) $raw['created_at'], 'UTC')->format('Y-m-d H:i:s'),
            'actor_user_id' => $actor === null ? null : (int) $actor,
            'action' => (string) $raw['action'],
            'subject_type' => isset($raw['subject_type']) ? (string) $raw['subject_type'] : null,
            'subject_id' => isset($raw['subject_id']) ? (string) $raw['subject_id'] : null,
            'subject_label' => isset($raw['subject_label']) ? (string) $raw['subject_label'] : null,
            'changes' => (string) $raw['changes'],
            'ip' => isset($raw['ip']) ? (string) $raw['ip'] : null,
        ];
    }

    /**
     * Takes the next number in the school's chain and computes this row's hash.
     */
    private function chain(): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Activity rows must be saved inside a transaction.');
        }

        $schoolId = (int) $this->getAttribute('school_id');

        // Lock the school's chain head: rows of one school are written one after another.
        $head = DB::table('schools')->where('id', $schoolId)->lockForUpdate()->first(['activity_seq', 'activity_head']);

        if ($head === null) {
            throw new LogicException("School [$schoolId] does not exist.");
        }

        $changes = $this->getAttribute('changes');

        $this->setRawAttributes(array_merge($this->getAttributes(), [
            'seq' => (int) $head->activity_seq + 1,
            'prev_hash' => $head->activity_head ?? ActivityChain::GENESIS,
            'created_at' => CarbonImmutable::now('UTC')->format('Y-m-d H:i:s'),
            'changes' => ActivityChain::canonicalJson(is_array($changes) ? $changes : []),
        ]));

        $hash = ActivityChain::hash($this->hashFields());
        $this->setRawAttributes(array_merge($this->getAttributes(), ['hash' => $hash]));

        DB::table('schools')->where('id', $schoolId)->update([
            'activity_seq' => (int) $head->activity_seq + 1,
            'activity_head' => $hash,
        ]);
    }
}
