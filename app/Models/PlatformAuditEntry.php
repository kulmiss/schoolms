<?php

declare(strict_types=1);

namespace App\Models;

use App\Activity\ActivityChain;
use App\Platform\PlatformLogBuilder;
use App\Tenancy\AppendOnly;
use App\Tenancy\AppendOnlyViolation;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * One line of the private platform log. Append-only and hash-chained like the school
 * activity log, but one chain for the whole platform. Write with App\Platform\PlatformAudit.
 *
 * @property int $id
 * @property int $seq
 * @property int|null $actor_user_id
 * @property int|null $target_school_id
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
 * @property-read School|null $targetSchool
 */
#[UseEloquentBuilder(PlatformLogBuilder::class)]
class PlatformAuditEntry extends Model implements AppendOnly
{
    public const UPDATED_AT = null;

    public const CHAIN = 'platform_audit';

    protected $table = 'platform_audit_log';

    protected $fillable = ['actor_user_id', 'target_school_id', 'action', 'subject_type', 'subject_id', 'subject_label', 'changes', 'ip'];

    protected function casts(): array
    {
        return [
            'seq' => 'integer',
            'actor_user_id' => 'integer',
            'target_school_id' => 'integer',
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
     * @return BelongsTo<School, $this>
     */
    public function targetSchool(): BelongsTo
    {
        return $this->belongsTo(School::class, 'target_school_id')->withTrashed();
    }

    /**
     * @param  array<string, mixed>  $options
     */
    public function save(array $options = []): bool
    {
        if ($this->exists) {
            throw new AppendOnlyViolation($this->getTable());
        }

        return DB::transaction(fn (): bool => parent::save($options));
    }

    public function delete(): ?bool
    {
        throw new AppendOnlyViolation($this->getTable());
    }

    /**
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

    protected static function booted(): void
    {
        static::creating(static function (PlatformAuditEntry $entry): void {
            $entry->chain();
        });

        static::updating(static fn () => throw new AppendOnlyViolation('platform_audit_log'));
        static::deleting(static fn () => throw new AppendOnlyViolation('platform_audit_log'));
    }

    /**
     * The stored fields in the shape ActivityChain::hash() expects (school_id = the target school, 0 = none).
     *
     * @return array{school_id: int, seq: int, prev_hash: string, created_at: string, actor_user_id: int|null, action: string, subject_type: string|null, subject_id: string|null, subject_label: string|null, changes: string, ip: string|null}
     */
    public function hashFields(): array
    {
        $raw = $this->getAttributes();
        $actor = $raw['actor_user_id'] ?? null;

        return [
            'school_id' => (int) ($raw['target_school_id'] ?? 0),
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

    private function chain(): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Platform log rows must be saved inside a transaction.');
        }

        // Create the head row once; then lock it so rows are written one after another.
        DB::table('chain_heads')->insertOrIgnore(['name' => self::CHAIN, 'seq' => 0, 'hash' => null]);
        $head = DB::table('chain_heads')->where('name', self::CHAIN)->lockForUpdate()->first(['seq', 'hash']);

        if ($head === null) {
            throw new LogicException('The platform log head is missing.');
        }

        $changes = $this->getAttribute('changes');

        $this->setRawAttributes(array_merge($this->getAttributes(), [
            'seq' => (int) $head->seq + 1,
            'prev_hash' => $head->hash ?? ActivityChain::GENESIS,
            'created_at' => CarbonImmutable::now('UTC')->format('Y-m-d H:i:s'),
            'changes' => ActivityChain::canonicalJson(is_array($changes) ? $changes : []),
        ]));

        $hash = ActivityChain::hash($this->hashFields());
        $this->setRawAttributes(array_merge($this->getAttributes(), ['hash' => $hash]));

        DB::table('chain_heads')->where('name', self::CHAIN)->update(['seq' => (int) $head->seq + 1, 'hash' => $hash]);
    }
}
