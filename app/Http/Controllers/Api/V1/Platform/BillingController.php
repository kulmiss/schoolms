<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Platform;

use App\Billing\Billing;
use App\Billing\BillingPdf;
use App\Billing\BillingPeriod;
use App\Billing\PlatformSettings;
use App\Billing\PriceRegions;
use App\Billing\Usage;
use App\Http\Controllers\Api\V1\School\BillingController as SchoolBilling;
use App\Models\Plan;
use App\Models\PlatformInvoice;
use App\Models\School;
use App\Models\UpgradeRequest;
use App\Platform\PlatformAudit;
use App\Schools\SchoolRules;
use App\Tenancy\CurrentSchool;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Super Admin billing (brief + D164): activate or renew a school's plan (makes an invoice),
 * mark invoices paid (makes a receipt) or void them, upgrade requests, our company details
 * and the price region of each country. Invoices are read across schools in a platform bypass.
 */
final class BillingController extends PlatformController
{
    public function __construct(
        private readonly CurrentSchool $context,
        private readonly Billing $billing,
        private readonly PlatformAudit $audit,
    ) {}

    public function invoices(Request $request): JsonResponse
    {
        $data = $request->validate([
            'status' => ['nullable', Rule::in([PlatformInvoice::UNPAID, PlatformInvoice::PAID, PlatformInvoice::VOID])],
            'search' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $search = trim((string) ($data['search'] ?? ''));
        $like = '%'.addcslashes($search, '%_\\').'%';

        $page = $this->context->bypass(fn () => PlatformInvoice::query()->with('school:id,ulid,name,code')
            ->when(isset($data['status']), fn ($q) => $q->where('status', $data['status']))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('number', 'like', $like)->orWhere('receipt_number', 'like', $like)
                ->orWhereHas('school', fn ($s) => $s->where('name', 'like', $like)->orWhere('code', 'like', $like))))
            ->orderByDesc('issued_on')->orderByDesc('id')->paginate(25));

        return response()->json([
            'data' => $page->getCollection()->map(fn (PlatformInvoice $i): array => SchoolBilling::invoiceRow($i) + [
                'school' => $i->school === null ? null : ['id' => $i->school->ulid, 'name' => $i->school->name, 'code' => $i->school->code],
            ])->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function pdf(Request $request, string $invoice, BillingPdf $pdf): Response
    {
        $data = $request->validate(['kind' => ['sometimes', Rule::in([BillingPdf::INVOICE, BillingPdf::RECEIPT])]]);
        $kind = $data['kind'] ?? BillingPdf::INVOICE;
        $row = $this->find($invoice);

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

    public function markPaid(Request $request, string $invoice): JsonResponse
    {
        $data = $request->validate([
            'paid_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.now()->addDay()->toDateString()],
            'method' => ['required', Rule::in(PlatformInvoice::METHODS)],
            'reference' => ['nullable', 'string', 'max:100'],
        ]);

        $row = $this->billing->markPaid($this->find($invoice), CarbonImmutable::parse($data['paid_on']), $data['method'], $data['reference'] ?? null);

        return response()->json(SchoolBilling::invoiceRow($row));
    }

    public function void(Request $request, string $invoice): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:500']]);

        return response()->json(SchoolBilling::invoiceRow($this->billing->void($this->find($invoice), trim($data['reason']))));
    }

    /** A school's plan, use and invoices, for its page in Super Admin. */
    public function school(School $school, Usage $usage, PriceRegions $regions): JsonResponse
    {
        $ends = $school->plan_ends_on === null ? null : CarbonImmutable::parse($school->plan_ends_on->toDateString());

        return response()->json([
            'region' => $regions->of($school->country),
            'period' => $school->billing_period,
            'packs' => (int) $school->plan_packs,
            'ends_on' => $ends?->toDateString(),
            'grace_ends_on' => $ends?->addDays(Billing::GRACE_DAYS)->toDateString(),
            'lapsed' => $school->billing_lapsed_at !== null,
            'usage' => $usage->report($school),
            'invoices' => $this->context->runAs($school, fn () => PlatformInvoice::query()->orderByDesc('issued_on')->orderByDesc('id')->limit(100)->get()
                ->map(fn (PlatformInvoice $i): array => SchoolBilling::invoiceRow($i))->values()),
        ]);
    }

    /** What an activation would cost and cover, before it is made. */
    public function quote(Request $request, School $school): JsonResponse
    {
        [$plan, $period, $packs] = $this->choice($request);
        $quote = $this->billing->quote($school, $plan, $period, $packs);
        $starts = $this->billing->nextStart($school, $plan, $packs);

        return response()->json($quote + [
            'starts_on' => $starts->toDateString(),
            'ends_on' => BillingPeriod::lastDay($starts, $period)->toDateString(),
        ]);
    }

    public function activate(Request $request, School $school): JsonResponse
    {
        [$plan, $period, $packs, $data] = $this->choice($request, ['reason' => ['required', 'string', 'min:3', 'max:500']]);
        $invoice = $this->billing->activate($school, $plan, $period, $packs, $this->staff($request), trim((string) $data['reason']));

        return response()->json(SchoolBilling::invoiceRow($invoice), 201);
    }

    public function requests(Request $request): JsonResponse
    {
        $data = $request->validate(['status' => ['nullable', Rule::in([UpgradeRequest::OPEN, UpgradeRequest::DONE, UpgradeRequest::DECLINED])]]);

        $rows = $this->context->bypass(fn () => UpgradeRequest::query()->with(['school:id,ulid,name,code,country', 'plan:id,key,name', 'user:id,name,email'])
            ->when(isset($data['status']), fn ($q) => $q->where('status', $data['status']))
            ->orderByDesc('id')->limit(200)->get());

        return response()->json(['data' => $rows->map(fn (UpgradeRequest $r): array => [
            'id' => $r->ulid,
            'school' => $r->school === null ? null : ['id' => $r->school->ulid, 'name' => $r->school->name, 'code' => $r->school->code, 'country' => $r->school->country],
            'plan' => $r->plan === null ? null : ['key' => $r->plan->key, 'name' => $r->plan->name],
            'period' => $r->period,
            'packs' => $r->packs,
            'message' => $r->message,
            'by' => $r->user === null ? null : ['name' => $r->user->name, 'email' => $r->user->email],
            'status' => $r->status,
            'created_at' => $r->created_at?->toIso8601ZuluString(),
        ])->values()]);
    }

    public function answerRequest(Request $request, string $upgradeRequest): JsonResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in([UpgradeRequest::DONE, UpgradeRequest::DECLINED])]]);
        $staff = $this->staff($request);

        $row = $this->context->bypass(fn (): UpgradeRequest => UpgradeRequest::query()->where('ulid', $upgradeRequest)->firstOrFail());
        $school = School::query()->findOrFail($row->school_id);

        DB::transaction(function () use ($row, $school, $data, $staff): void {
            $this->context->runAs($school, function () use ($row, $data, $staff): void {
                $locked = UpgradeRequest::query()->whereKey($row->id)->lockForUpdate()->firstOrFail();

                if ($locked->status !== UpgradeRequest::OPEN) {
                    abort(409, __('This request was already answered.'));
                }

                $locked->forceFill(['status' => $data['status'], 'handled_by' => $staff->id, 'handled_at' => now()])->save();
            });

            $this->audit->record('billing.request_'.$data['status'], $school, ['type' => 'upgrade_request', 'id' => $row->ulid, 'label' => $school->name]);
        });

        return response()->json(['ok' => true]);
    }

    public function settings(PlatformSettings $settings, PriceRegions $regions): JsonResponse
    {
        return response()->json(['company' => $settings->company(), 'regions' => $regions->stored()]);
    }

    public function updateSettings(Request $request, PlatformSettings $settings): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'address' => ['present', 'nullable', 'string', 'max:300'],
            'email' => ['present', 'nullable', 'email', 'max:190'],
            'phone' => ['present', 'nullable', 'string', 'max:40'],
            'tax_id' => ['present', 'nullable', 'string', 'max:60'],
            'tax_name' => ['present', 'nullable', 'string', 'max:30'],
            // Hundredths of a percent: 1500 = 15%. At most 50%.
            'tax_rate' => ['required', 'integer', 'min:0', 'max:5000'],
        ]);

        $old = $settings->company();
        $new = [
            'name' => trim($data['name']),
            'address' => trim((string) ($data['address'] ?? '')),
            'email' => trim((string) ($data['email'] ?? '')),
            'phone' => trim((string) ($data['phone'] ?? '')),
            'tax_id' => trim((string) ($data['tax_id'] ?? '')),
            'tax_name' => trim((string) ($data['tax_name'] ?? '')),
            'tax_rate' => (int) $data['tax_rate'],
        ];

        $changes = [];

        foreach ($new as $field => $value) {
            if ($old[$field] !== $value) {
                $changes[$field] = ['old' => $old[$field], 'new' => $value];
            }
        }

        if ($changes !== []) {
            DB::transaction(function () use ($settings, $new, $changes): void {
                $settings->setCompany($new);
                $this->audit->record('billing.company_changed', null, ['type' => 'settings', 'id' => 'company', 'label' => $new['name']], $changes);
            });
        }

        return response()->json(['company' => $settings->company()]);
    }

    public function setRegion(Request $request, PriceRegions $regions): JsonResponse
    {
        $data = $request->validate([
            'country' => ['required', 'string', 'size:2', function (string $attribute, mixed $value, \Closure $fail): void {
                if (! SchoolRules::isCountry(strtoupper((string) $value))) {
                    $fail(__('Choose a valid country.'));
                }
            }],
            'region' => ['required', Rule::in(PriceRegions::ALL)],
        ]);

        $country = strtoupper($data['country']);
        $old = $regions->of($country);

        if ($old !== $data['region']) {
            DB::transaction(function () use ($regions, $country, $old, $data): void {
                $regions->set($country, $data['region']);
                $this->audit->record('billing.region_changed', null, ['type' => 'country', 'id' => $country, 'label' => $country], [
                    'region' => ['old' => $old, 'new' => $data['region']],
                ]);
            });
        }

        return response()->json(['country' => $country, 'region' => $data['region']]);
    }

    /**
     * @param  array<string, list<mixed>>  $more  more rules checked in the same step
     * @return array{0: Plan, 1: string, 2: int, 3: array<string, mixed>}
     */
    private function choice(Request $request, array $more = []): array
    {
        $data = $request->validate([
            'plan' => ['required', 'string', Rule::exists('plans', 'key')],
            'period' => ['required', Rule::in(BillingPeriod::ALL)],
            'packs' => ['sometimes', 'integer', 'min:0', 'max:'.Billing::MAX_PACKS],
        ] + $more);

        return [Plan::query()->where('key', $data['plan'])->firstOrFail(), (string) $data['period'], (int) ($data['packs'] ?? 0), $data];
    }

    private function find(string $ulid): PlatformInvoice
    {
        return $this->context->bypass(fn (): PlatformInvoice => PlatformInvoice::query()->where('ulid', $ulid)->firstOrFail());
    }
}
