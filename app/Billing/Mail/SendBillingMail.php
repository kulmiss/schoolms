<?php

declare(strict_types=1);

namespace App\Billing\Mail;

use App\Billing\BillingPdf;
use App\Models\PlatformInvoice;
use App\Models\School;
use App\Money\Money;
use App\Tenancy\CurrentSchool;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Mail;

/** Emails an invoice or receipt PDF to the school owner, in the background. */
final class SendBillingMail implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public const INVOICE = BillingPdf::INVOICE;

    public const RECEIPT = BillingPdf::RECEIPT;

    public int $tries = 3;

    /** Seconds between tries (the mail server may be down for a moment). */
    public int $backoff = 300;

    /**
     * @param  self::INVOICE|self::RECEIPT  $kind
     */
    public function __construct(public readonly int $invoiceId, public readonly string $kind) {}

    public function handle(CurrentSchool $context, BillingPdf $pdf): void
    {
        // Local work: nothing leaves the server (same switch as school notifications).
        if ((bool) config('schoolms.notifications.fake')) {
            return;
        }

        $invoice = $context->bypass(fn (): ?PlatformInvoice => PlatformInvoice::query()->find($this->invoiceId));
        $school = $invoice === null ? null : School::query()->with('owner')->find($invoice->school_id);
        $email = $school?->owner->email ?? null;

        if ($invoice === null || $school === null || $email === null || $email === '') {
            return;
        }

        if ($this->kind === self::INVOICE && $invoice->status !== PlatformInvoice::UNPAID) {
            return;
        }

        $total = Money::format($invoice->total, $invoice->currency);

        if ($this->kind === self::RECEIPT) {
            $number = (string) $invoice->receipt_number;
            $subject = (string) __('Receipt :number from SchoolMS', ['number' => $number]);
            $body = (string) __('Thank you. We received :total for :school (invoice :invoice). Your receipt is attached.', [
                'total' => $total, 'school' => $school->name, 'invoice' => $invoice->number,
            ]);
        } else {
            $number = $invoice->number;
            $subject = (string) __('Invoice :number from SchoolMS', ['number' => $number]);
            $body = (string) __('Your :plan plan for :school runs from :from to :to. Amount due: :total by :due. The invoice is attached.', [
                'plan' => $invoice->plan_name, 'school' => $school->name, 'total' => $total,
                'from' => $invoice->starts_on->format('j M Y'), 'to' => $invoice->ends_on->format('j M Y'), 'due' => $invoice->due_on->format('j M Y'),
            ]);
        }

        Mail::to($email)->send(new BillingMail($subject, $body, $number.'.pdf', $pdf->render($invoice, $this->kind)));
    }
}
