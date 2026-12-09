<?php

declare(strict_types=1);

namespace App\Operations;

use App\Backups\Backups;
use App\Models\ClosureRequest;
use App\Models\FeedbackReport;
use App\Models\Membership;
use App\Models\Plan;
use App\Models\PlatformInvoice;
use App\Models\School;
use App\Models\UpgradeRequest;
use App\Operations\Checks\DiskCheck;
use App\Tenancy\CurrentSchool;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** The owner's daily summary (brief §9): yesterday in a few lines, by email + Telegram. */
final class DailySummary
{
    public function __construct(private readonly Backups $backups, private readonly CurrentSchool $context) {}

    /** @return array{subject: string, text: string} */
    public function for(CarbonImmutable $day): array
    {
        $from = $day->utc()->startOfDay();
        $to = $from->addDay();
        $date = $from->toDateString();

        return $this->context->bypass(function () use ($from, $to, $date): array {
            $real = School::query()->where('is_demo', false);
            $open = (clone $real)->where('status', '!=', School::STATUS_CLOSED)->count();
            $new = (clone $real)->where('created_at', '>=', $from)->where('created_at', '<', $to)->count();
            $freePlan = Plan::query()->where('key', 'free')->value('id');
            $paying = (clone $real)->where('status', '!=', School::STATUS_CLOSED)->where('plan_id', '!=', $freePlan)->count();
            $people = Membership::query()->where('status', Membership::STATUS_ACTIVE)
                ->whereIn('school_id', (clone $real)->select('id'))->distinct()->count('user_id');

            $paid = PlatformInvoice::query()->where('status', PlatformInvoice::PAID)->whereDate('paid_on', $date);
            $unpaid = PlatformInvoice::query()->where('status', PlatformInvoice::UNPAID);
            $paidCount = (clone $paid)->count();
            $unpaidCount = (clone $unpaid)->count();

            $upgrades = UpgradeRequest::query()->where('status', UpgradeRequest::OPEN)->count();
            $feedback = FeedbackReport::query()->where('created_at', '>=', $from)->where('created_at', '<', $to)->count();
            $closures = ClosureRequest::query()->where('status', ClosureRequest::OPEN)->count();

            $failed = DB::table((string) config('queue.failed.table', 'failed_jobs'))
                ->where('failed_at', '>=', $from->toDateTimeString())->where('failed_at', '<', $to->toDateTimeString())->count();
            $latest = $this->backups->latest();
            $backup = $latest === null
                ? 'none yet'
                : CarbonImmutable::createFromTimestampUTC((int) filemtime($latest))->format('Y-m-d H:i').' UTC ('.self::size((int) filesize($latest)).')';
            $disk = DiskCheck::freePercent();

            $lines = [
                "Schools: $open open (+$new new), $paying on a paid plan",
                'People: '.number_format($people).' active',
                "Money: $paidCount ".($paidCount === 1 ? 'invoice' : 'invoices').' paid ('.self::usd((int) (clone $paid)->sum('total')).'), '
                    ."$unpaidCount unpaid (".self::usd((int) (clone $unpaid)->sum('total')).')',
                "Waiting for you: $upgrades upgrade ".($upgrades === 1 ? 'request' : 'requests').", $feedback new feedback, $closures closing ".($closures === 1 ? 'request' : 'requests'),
                'Health: '.ErrorCounter::onDay($date)." errors, $failed failed jobs, last backup $backup".($disk === null ? '' : ", disk $disk% free"),
            ];

            return ['subject' => "SchoolMS daily summary — $date", 'text' => implode("\n", $lines)];
        });
    }

    private static function usd(int $cents): string
    {
        return '$'.number_format($cents / 100, 2);
    }

    private static function size(int $bytes): string
    {
        return $bytes >= 1_048_576 ? round($bytes / 1_048_576, 1).' MB' : max(1, (int) round($bytes / 1024)).' KB';
    }
}
