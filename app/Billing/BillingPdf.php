<?php

declare(strict_types=1);

namespace App\Billing;

use App\Models\PlatformInvoice;
use App\Money\Money;
use App\Pdf\PdfRenderer;
use Carbon\CarbonInterface;

/** The invoice and receipt PDFs (D164), always on A4, always in USD. */
final class BillingPdf
{
    public const INVOICE = 'invoice';

    public const RECEIPT = 'receipt';

    public function __construct(private readonly PdfRenderer $pdf) {}

    /**
     * @param  self::INVOICE|self::RECEIPT  $kind
     */
    public function render(PlatformInvoice $invoice, string $kind): string
    {
        $data = $this->content($invoice, $kind);

        return $this->pdf->render([view('billing.invoice', ['d' => $data])->render()], 'A4', $data['title'].' '.$data['number']);
    }

    /**
     * @param  self::INVOICE|self::RECEIPT  $kind
     * @return array<string, mixed>
     */
    public function content(PlatformInvoice $invoice, string $kind): array
    {
        if ($kind === self::RECEIPT && $invoice->receipt_number === null) {
            throw new \LogicException('This invoice has no receipt yet.');
        }

        $money = fn (int $cents): string => Money::format($cents, $invoice->currency);
        $day = fn (CarbonInterface $date): string => $date->format('j M Y');
        $paid = $invoice->paid_on === null ? null : [
            'receipt' => (string) $invoice->receipt_number,
            'on' => $day($invoice->paid_on),
            'method' => self::methodLabel((string) $invoice->paid_method),
            'reference' => $invoice->paid_reference,
        ];
        $buyer = $invoice->buyer;

        return [
            'kind' => $kind,
            'title' => $kind === self::RECEIPT ? (string) __('RECEIPT') : (string) __('INVOICE'),
            'number' => $kind === self::RECEIPT ? (string) $invoice->receipt_number : $invoice->number,
            'invoice_number' => $invoice->number,
            'issued' => $day($kind === self::RECEIPT && $invoice->paid_on !== null ? $invoice->paid_on : $invoice->issued_on),
            'due' => $day($invoice->due_on),
            'period' => $day($invoice->starts_on).' – '.$day($invoice->ends_on),
            'seller' => $invoice->seller,
            'buyer' => [
                'name' => (string) ($buyer['name'] ?? ''),
                'code' => (string) ($buyer['code'] ?? ''),
                'contact' => (string) ($buyer['contact'] ?? ''),
                'email' => (string) ($buyer['email'] ?? ''),
                'country' => (string) ($buyer['country'] ?? ''),
            ],
            'lines' => array_map(fn (array $l): array => [$l['label'], (string) $l['quantity'], $money($l['unit']), $money($l['amount'])], $invoice->lines),
            'subtotal' => $money($invoice->subtotal),
            'tax_label' => $invoice->tax_rate > 0 ? ($invoice->tax_name ?? (string) __('Tax')).' ('.self::percent($invoice->tax_rate).')' : null,
            'tax' => $money($invoice->tax),
            'total' => $money($invoice->total),
            'paid' => $paid,
            'void' => $kind === self::INVOICE && $invoice->status === PlatformInvoice::VOID ? (string) $invoice->void_reason : null,
        ];
    }

    /** 1500 → "15%", 1250 → "12.5%", 725 → "7.25%". */
    public static function percent(int $hundredths): string
    {
        $whole = intdiv($hundredths, 100);
        $rest = rtrim(sprintf('%02d', $hundredths % 100), '0');

        return $whole.($rest === '' ? '' : '.'.$rest).'%';
    }

    public static function methodLabel(string $method): string
    {
        return (string) match ($method) {
            'bank' => __('Bank'),
            'mobile' => __('Mobile money'),
            'card' => __('Card'),
            'cash' => __('Cash'),
            default => __('Other'),
        };
    }
}
