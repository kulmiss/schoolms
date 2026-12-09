<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\School;

use App\Access\Access;
use App\Billing\Billing;
use App\Billing\BillingPdf;
use App\Billing\BillingPeriod;
use App\Billing\PriceRegions;
use App\Billing\TellPlatform;
use App\Billing\Usage;
use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\PlatformInvoice;
use App\Models\School;
use App\Models\UpgradeRequest;
use App\Money\Money;
use App\Schools\PlanLimits;
use App\Tenancy\CurrentSchool;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * The school owner's "Plan & billing" page: the plan, its end date, use against the limits,
 * our invoices and receipts, and the upgrade request form (brief). Only the owner sees it.
 * These routes still work when the school is read-only (EnsureSchoolActive), so an owner
 * whose plan ran out can always ask for a renewal.
 */
final class BillingController extends Controller
{
    public function __construct(
        private readonly CurrentSchool $context,
        private readonly Access $access,
    ) {}

    public function show(Request $request, PriceRegions $regions, Usage $usage, PlanLimits $limits): JsonResponse
    {
        $school = $this->ownerSchool($request);
        $region = $regions->of($school->country);
        $plan = $limits->plan($school);
        $ends = $school->plan_ends_on === null ? null : CarbonImmutable::parse($school->plan_ends_on->toDateString());
        $open = UpgradeRequest::query()->with('plan')->where('status', UpgradeRequest::OPEN)->latest('id')->first();

        return response()->json([
            'plan' => $plan === null ? null : ['key' => $plan->key, 'name' => $plan->name],
            'period' => $school->billing_period,
            'packs' => (int) $school->plan_packs,
            'ends_on' => $ends?->toDateString(),
            'grace_ends_on' => $ends?->addDays(Billing::GRACE_DAYS)->toDateString(),
            'days_left' => $ends === null ? null : (int) Billing::today($school)->diffInDays($ends, false),
            'read_only' => $school->status === School::STATUS_READ_ONLY,
            // The demo school is never billed: the page shows the plan but no request form.
            'demo' => $school->is_demo,
            'usage' => $usage->report($school),
            'prices' => Plan::query()->where('is_active', true)->orderBy('sort')->get()
                ->filter(fn (Plan $p): bool => $p->monthlyPrice($region) !== null)
                ->map(fn (Plan $p): array => [
                    'key' => $p->key,
                    'name' => $p->name,
                    'max_students' => $p->max_students,
                    'max_branches' => $p->max_branches,
                    'prices' => array_combine(BillingPeriod::ALL, array_map(fn (string $period): int => BillingPeriod::price((int) $p->monthlyPrice($region), $period), BillingPeriod::ALL)),
                    'pack' => $p->packPrice($region) === null ? null : array_combine(BillingPeriod::ALL, array_map(fn (string $period): int => BillingPeriod::price((int) $p->packPrice($region), $period), BillingPeriod::ALL)),
                ])->values(),
            'invoices' => PlatformInvoice::query()->orderByDesc('issued_on')->orderByDesc('id')->limit(100)->get()
                ->map(fn (PlatformInvoice $i): array => self::invoiceRow($i))->values(),
            'request' => $open === null ? null : [
                'id' => $open->ulid,
                'plan' => $open->plan->name ?? '',
                'period' => $open->period,
                'packs' => $open->packs,
                'created_at' => $open->created_at?->toIso8601ZuluString(),
            ],
        ]);
    }

    public function pdf(Request $request, string $invoice, BillingPdf $pdf): Response
    {
        $this->ownerSchool($request);
        $data = $request->validate(['kind' => ['sometimes', Rule::in([BillingPdf::INVOICE, BillingPdf::RECEIPT])]]);
        $kind = $data['kind'] ?? BillingPdf::INVOICE;
        $row = PlatformInvoice::query()->where('ulid', $invoice)->firstOrFail();

        if ($kind === BillingPdf::RECEIPT && $row->receipt_number === null) {
            abort(404);
        }

        $number = $kind === BillingPdf::RECEIPT ? (string) $row->receipt_number : $row->number;

        return response($pdf->render($row, $kind), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$number.'.pdf"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function requestUpgrade(Request $request, PriceRegions $regions): JsonResponse
    {
        $school = $this->ownerSchool($request);
        $user = $this->currentUser($request);

        if ($school->is_demo) {
            abort(422, __('The demo school is not billed.'));
        }

        $data = $request->validate([
            'plan' => ['required', 'string', Rule::exists('plans', 'key')->where('is_active', true)],
            'period' => ['required', Rule::in(BillingPeriod::ALL)],
            'packs' => ['sometimes', 'integer', 'min:0', 'max:'.Billing::MAX_PACKS],
            'message' => ['nullable', 'string', 'max:1000'],
        ]);

        $plan = Plan::query()->where('key', $data['plan'])->firstOrFail();
        $region = $regions->of($school->country);
        $packs = (int) ($data['packs'] ?? 0);

        if ($plan->monthlyPrice($region) === null) {
            abort(422, __('This plan cannot be bought.'));
        }

        if ($packs > 0 && $plan->packPrice($region) === null) {
            abort(422, __('This plan has no extra student packs.'));
        }

        $message = isset($data['message']) ? trim((string) $data['message']) : '';

        $row = DB::transaction(function () use ($school, $user, $plan, $data, $packs, $message): UpgradeRequest {
            // One open request at a time: two quick clicks never make two.
            School::query()->whereKey($school->id)->lockForUpdate()->first();

            if (UpgradeRequest::query()->where('status', UpgradeRequest::OPEN)->exists()) {
                abort(409, __('You already sent a request. We will answer soon.'));
            }

            return UpgradeRequest::query()->create([
                'user_id' => $user->id,
                'plan_id' => $plan->id,
                'period' => $data['period'],
                'packs' => $packs,
                'message' => $message === '' ? null : $message,
                'status' => UpgradeRequest::OPEN,
            ]);
        });

        TellPlatform::send(
            (string) __('Upgrade request: :school', ['school' => $school->name]),
            (string) __(":school (:code, :country) asks for :plan, :period:packs.\nFrom: :name <:email>\n:message", [
                'school' => $school->name,
                'code' => $school->code,
                'country' => (string) $school->country,
                'plan' => $plan->name,
                'period' => Billing::periodLabel((string) $data['period']),
                'packs' => $packs > 0 ? ', '.__('+:count extra 500-student packs', ['count' => (string) $packs]) : '',
                'name' => $user->name,
                'email' => (string) $user->email,
                'message' => $message,
            ]),
        );

        return response()->json(['id' => $row->ulid], 201);
    }

    /**
     * @return array<string, mixed>
     */
    public static function invoiceRow(PlatformInvoice $i): array
    {
        return [
            'id' => $i->ulid,
            'number' => $i->number,
            'plan' => $i->plan_name,
            'period' => $i->period,
            'starts_on' => $i->starts_on->toDateString(),
            'ends_on' => $i->ends_on->toDateString(),
            'issued_on' => $i->issued_on->toDateString(),
            'due_on' => $i->due_on->toDateString(),
            'total' => $i->total,
            'total_text' => Money::format($i->total, $i->currency),
            'status' => $i->status,
            'paid_on' => $i->paid_on?->toDateString(),
            'receipt_number' => $i->receipt_number,
            'void_reason' => $i->void_reason,
        ];
    }

    private function ownerSchool(Request $request): School
    {
        if (! $this->access->isOwner($this->currentUser($request))) {
            abort(403);
        }

        return $this->context->get() ?? abort(403);
    }
}
