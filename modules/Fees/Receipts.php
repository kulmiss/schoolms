<?php

declare(strict_types=1);

namespace Modules\Fees;

use App\Models\Membership;
use App\Models\School;
use App\Money\Money;
use App\Pdf\PdfRenderer;
use App\Schools\SchoolBrand;
use App\Schools\SchoolDates;
use Modules\Fees\Models\Payment;
use Modules\Fees\Models\PaymentAllocation;
use Modules\Fees\Models\StudentCharge;
use Modules\Students\Enrollments;
use Modules\Students\Models\Enrollment;

/** The receipt paper: A4 / Letter, or an 80 mm till roll (brief). */
final class Receipts
{
    public const PAPERS = ['A4', 'Letter', 'R80'];

    public function __construct(
        private readonly PdfRenderer $pdf,
        private readonly SchoolBrand $brand,
    ) {}

    /**
     * @param  'A4'|'Letter'|'R80'  $paper
     */
    public function pdf(School $school, Payment $payment, string $paper): string
    {
        $html = view('fees::receipt', [
            'roll' => $paper === 'R80',
            'school' => ['name' => $school->name, 'color' => $this->brand->color($school), 'logo' => $paper === 'R80' ? null : $this->brand->logoDataUri($school)],
            'r' => $this->content($school, $payment),
        ])->render();

        return $this->pdf->render([$html], $paper, (string) __('Receipt :number', ['number' => $payment->receipt_no]));
    }

    /**
     * @return array<string, mixed>
     */
    public function content(School $school, Payment $payment): array
    {
        $money = fn (int $minor): string => Money::format($minor, $school->currency);
        $parts = PaymentAllocation::query()->where('payment_id', $payment->id)->orderBy('id')->get();
        $what = StudentCharge::query()->whereIn('id', $parts->pluck('student_charge_id')->all())->pluck('description', 'id');
        $student = $payment->student;
        $place = Enrollment::query()->with('section.schoolClass')->where('student_id', $payment->student_id)->orderByDesc('starts_on')->orderByDesc('id')->first();
        $by = $payment->received_by === null ? null : Membership::query()->with('user')->find($payment->received_by);

        return [
            'number' => $payment->receipt_no,
            'date' => SchoolDates::day($school, $payment->paid_on->toDateString()),
            'branch' => $payment->branch->name ?? '',
            'student' => $student?->fullName() ?? '',
            'student_number' => $student->student_no ?? '',
            'class' => $place === null ? '' : Enrollments::sectionLabel($place->section),
            'lines' => [
                ...$parts->map(fn (PaymentAllocation $p): array => [(string) ($what->get($p->student_charge_id) ?? ''), $money($p->amount)])->all(),
                // Extra money (D92): shown with its state at the time of printing.
                ...($payment->advance > 0 ? [[(string) match ($payment->advance_status) {
                    'approved' => __('Extra money: kept as credit'),
                    'refused' => __('Extra money: to be given back'),
                    default => __('Extra money: waiting for the owner'),
                }, $money($payment->advance)]] : []),
            ],
            'total' => $money($payment->amount),
            'balance' => $money($payment->balance_after),
            'method' => match ($payment->method) {
                'bank' => (string) __('Bank'),
                'mobile' => (string) __('Mobile money'),
                default => (string) __('Cash'),
            },
            'reference' => $payment->reference,
            'received_by' => (string) ($by->user->name ?? ''),
            'voided' => $payment->voided_at === null ? null : ['reason' => (string) $payment->void_reason],
        ];
    }
}
