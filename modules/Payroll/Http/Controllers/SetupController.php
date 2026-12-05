<?php

declare(strict_types=1);

namespace Modules\Payroll\Http\Controllers;

use App\Access\Access;
use App\Http\Controllers\Controller;
use App\Models\Membership;
use App\Models\School;
use App\Money\Money;
use App\Tenancy\CurrentSchool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Payroll\Models\PayItem;
use Modules\Payroll\Models\StaffPay;
use Modules\Payroll\Models\StaffPayItem;
use Modules\Payroll\PayrollDesk;
use Modules\Staff\Models\StaffProfile;

/** Payroll setup, owner only (D153): allowances, the school's deduction rules (D155), each person's pay. */
final class SetupController extends Controller
{
    public function __construct(
        private readonly PayrollDesk $desk,
        private readonly Access $access,
        private readonly CurrentSchool $context,
    ) {}

    public function items(Request $request): JsonResponse
    {
        $this->desk->ownerOnly($this->currentUser($request));

        return response()->json(['currency' => $this->school()->currency,
            'data' => $this->presentItems(PayItem::query()->orderBy('position')->orderBy('id')->get())]);
    }

    public function addItem(Request $request): JsonResponse
    {
        $this->desk->ownerOnly($this->currentUser($request));
        $item = PayItem::query()->create($this->itemInput($request, null) + ['position' => (int) PayItem::query()->max('position') + 1]);

        return response()->json($this->presentItems(collect([$item]))[0], 201);
    }

    public function saveItem(Request $request, PayItem $item): JsonResponse
    {
        $this->desk->ownerOnly($this->currentUser($request));
        $item->update($this->itemInput($request, $item) + $request->validate(['active' => ['required', 'boolean']]));

        return response()->json($this->presentItems(collect([$item->refresh()]))[0]);
    }

    /** Every active staff member with their pay (or none yet). */
    public function staff(Request $request): JsonResponse
    {
        $this->desk->ownerOnly($this->currentUser($request));
        $currency = $this->school()->currency;
        $members = Membership::query()->with('user:id,name')->where('status', Membership::STATUS_ACTIVE)->get()
            ->filter(fn (Membership $m): bool => $m->user !== null && $this->access->isStaff($m->user))
            ->sortBy(fn (Membership $m): string => mb_strtolower((string) $m->user?->name))->values();
        $pays = StaffPay::query()->whereIn('membership_id', $members->pluck('id'))->get()->keyBy('membership_id');
        $own = StaffPayItem::query()->whereIn('staff_pay_id', $pays->pluck('id'))->get()->groupBy('staff_pay_id');
        $items = PayItem::query()->whereIn('id', $own->flatten()->pluck('pay_item_id'))->get()->keyBy('id');
        $jobs = StaffProfile::query()->whereIn('membership_id', $members->pluck('id'))->pluck('job_title', 'membership_id');

        return response()->json(['currency' => $currency, 'data' => array_values($members->map(function (Membership $m) use ($pays, $own, $items, $jobs, $currency): array {
            $pay = $pays->get($m->id);

            return ['id' => $m->ulid, 'name' => (string) $m->user?->name, 'job_title' => $jobs->get($m->id),
                'basic' => $pay === null ? null : Money::toDecimal($pay->basic, $currency), 'on_payroll' => $pay !== null && $pay->on_payroll,
                'items' => $pay === null ? [] : array_values(($own->get($pay->id) ?? collect())->map(fn (StaffPayItem $i): array => [
                    'item' => $items->get($i->pay_item_id)?->ulid, 'excluded' => $i->excluded,
                    'value' => $i->value === null ? null : $this->showValue((string) $items->get($i->pay_item_id)?->method, $i->value, $currency)])->all())];
        })->all())]);
    }

    public function savePerson(Request $request, Membership $membership): JsonResponse
    {
        $this->desk->ownerOnly($this->currentUser($request));
        ($membership->user !== null && $this->access->isStaff($membership->user)) || abort(404);
        $currency = $this->school()->currency;
        $data = $request->validate(['basic' => ['required', 'string', 'max:20'], 'on_payroll' => ['required', 'boolean'],
            'items' => ['present', 'array', 'max:50'], 'items.*.item' => ['required', 'string', 'max:30'],
            'items.*.excluded' => ['required', 'boolean'], 'items.*.value' => ['nullable', 'string', 'max:20']]);
        $basic = Money::parse((string) $data['basic'], $currency);
        $basic !== null || throw ValidationException::withMessages(['basic' => __('Write the basic pay as an amount, like 25000.00.')]);
        $rows = [];

        foreach ((array) $data['items'] as $i => $row) {
            $item = PayItem::query()->where('ulid', (string) $row['item'])->first()
                ?? throw ValidationException::withMessages(["items.$i.item" => __('This pay item cannot be found.')]);
            $value = ($row['value'] ?? null) === null || trim((string) $row['value']) === '' ? null : $this->readValue($item->method, (string) $row['value'], $currency, "items.$i.value");
            $rows[$item->id] = ['value' => $value, 'excluded' => (bool) $row['excluded']];
        }

        DB::transaction(function () use ($membership, $basic, $data, $rows): void {
            $pay = StaffPay::query()->updateOrCreate(['membership_id' => $membership->id], ['basic' => $basic, 'on_payroll' => (bool) $data['on_payroll']]);
            StaffPayItem::query()->where('staff_pay_id', $pay->id)->delete();

            foreach ($rows as $itemId => $row) {
                StaffPayItem::query()->create($row + ['staff_pay_id' => $pay->id, 'pay_item_id' => $itemId]);
            }
        });

        return response()->json(['ok' => true]);
    }

    /**
     * @return array{name: string, kind: string, method: string, value: int, cap: int|null, for_everyone: bool}
     */
    private function itemInput(Request $request, ?PayItem $existing): array
    {
        $currency = $this->school()->currency;
        $data = $request->validate(['name' => ['required', 'string', 'max:60'], 'kind' => ['required', Rule::in(['allowance', 'deduction'])],
            'method' => ['required', Rule::in(['fixed', 'basic', 'gross'])], 'value' => ['required', 'string', 'max:20'],
            'cap' => ['nullable', 'string', 'max:20'], 'for_everyone' => ['required', 'boolean']]);
        $name = trim((string) $data['name']);
        $name !== '' || throw ValidationException::withMessages(['name' => __('Write a name.')]);
        PayItem::query()->when($existing !== null, fn ($q) => $q->whereKeyNot($existing?->id))->pluck('name')
            ->contains(fn (string $n): bool => mb_strtolower($n) === mb_strtolower($name))
            && throw ValidationException::withMessages(['name' => __('This name is already used.')]);
        $method = (string) $data['method'];

        if ($data['kind'] === 'allowance' && $method === 'gross') {
            throw ValidationException::withMessages(['method' => __('An allowance can be a fixed amount or a share of the basic pay.')]);
        }

        $cap = ($data['cap'] ?? null) === null || trim((string) $data['cap']) === '' ? null : Money::parse((string) $data['cap'], $currency);

        if (($data['cap'] ?? null) !== null && trim((string) $data['cap']) !== '' && $cap === null) {
            throw ValidationException::withMessages(['cap' => __('Write the highest amount, like 2000.00.')]);
        }

        return ['name' => $name, 'kind' => (string) $data['kind'], 'method' => $method,
            'value' => $this->readValue($method, (string) $data['value'], $currency, 'value'), 'cap' => $method === 'fixed' ? null : $cap,
            'for_everyone' => (bool) $data['for_everyone']];
    }

    /** An amount (fixed) or a percent (0–100, up to 2 decimals) in basis points. */
    private function readValue(string $method, string $text, string $currency, string $field): int
    {
        if ($method === 'fixed') {
            return Money::parse($text, $currency) ?? throw ValidationException::withMessages([$field => __('Write an amount, like 5000.00.')]);
        }

        $clean = str_replace(',', '.', trim($text));

        if (preg_match('/^\d{1,3}(\.\d{1,2})?$/', $clean) !== 1 || (float) $clean > 100) {
            throw ValidationException::withMessages([$field => __('Write a percent from 0 to 100, like 7.5.')]);
        }

        [$whole, $part] = array_pad(explode('.', $clean), 2, '');

        return (int) $whole * 100 + (int) str_pad($part, 2, '0');
    }

    private function showValue(string $method, int $value, string $currency): string
    {
        return $method === 'fixed' ? Money::toDecimal($value, $currency) : rtrim(rtrim(number_format($value / 100, 2, '.', ''), '0'), '.');
    }

    /**
     * @param  Collection<int, PayItem>  $list
     * @return list<array<string, mixed>>
     */
    private function presentItems(Collection $list): array
    {
        $currency = $this->school()->currency;

        return array_values($list->map(fn (PayItem $i): array => ['id' => $i->ulid, 'name' => $i->name, 'kind' => $i->kind, 'method' => $i->method,
            'value' => $this->showValue($i->method, $i->value, $currency), 'cap' => $i->cap === null ? null : Money::toDecimal($i->cap, $currency),
            'for_everyone' => $i->for_everyone, 'active' => $i->active])->values()->all());
    }

    private function school(): School
    {
        return School::query()->findOrFail($this->context->idOrFail());
    }
}
