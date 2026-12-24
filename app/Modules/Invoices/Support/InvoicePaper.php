<?php

declare(strict_types=1);

namespace App\Modules\Invoices\Support;

use App\Modules\Invoices\Actions\MakeFinal;
use App\Modules\Invoices\Models\Invoice;
use App\Modules\Invoices\Models\InvoiceLine;
use App\Support\India\Countries;
use App\Support\Money\InWords;
use App\Support\Money\Money;
use App\Support\Pdf\Pdf;

/** What is printed. The screen, the PDF and the customer's page all use this, so they always say the same. */
final readonly class InvoicePaper
{
    public function __construct(private Pdf $pdf, private MakeFinal $final) {}

    /** @return array<string, mixed> */
    public function data(Invoice $invoice): array
    {
        $invoice->loadMissing('lines', 'customer', 'against');
        /** @var array<string, mixed> $shows */
        $shows = $invoice->shows ?? $this->final->shows($invoice);
        $money = fn (int $amount): string => Money::format($amount, $invoice->currency);
        $sgst = is_string($shows['sgst_name']) ? $shows['sgst_name'] : 'SGST';

        return [
            'title' => match ($invoice->kind) {
                'credit_note' => 'Credit note', 'debit_note' => 'Debit note', default => $invoice->supply?->title(),
            },
            'draft' => ! $invoice->isFinal(),
            'number' => $invoice->number,
            'dated' => $invoice->dated->format('j F Y'),
            'due' => $invoice->due_on?->format('j F Y'),
            'po' => $invoice->po_number,
            'reason' => $invoice->reason,
            'notes' => $invoice->notes,
            ...$shows,
            'country' => Countries::name(is_array($shows['buyer']) && is_string($shows['buyer']['country'] ?? null) ? $shows['buyer']['country'] : 'IN'),
            'wording' => $invoice->supply?->wording(),
            'hasTax' => $invoice->supply?->hasTax() ?? false,
            'hasCodes' => $invoice->lines->contains(fn (InvoiceLine $l): bool => filled($l->sac)),
            'lines' => $invoice->lines->map(fn (InvoiceLine $l): array => [
                'description' => $l->description,
                'sac' => $l->sac,
                'quantity' => rtrim(rtrim(number_format($l->quantity_thousandths / 1000, 3, '.', ''), '0'), '.').($l->unit === null ? '' : ' '.$l->unit),
                'rate' => $money($l->rate),
                'gst' => rtrim(rtrim(number_format($l->gst_rate_hundredths / 100, 2, '.', ''), '0'), '.').'%',
                'net' => $money($l->net),
            ])->all(),
            'sums' => array_values(array_filter([
                ['Before tax', $money($invoice->net)],
                $invoice->cgst === 0 ? null : ['CGST', $money($invoice->cgst)],
                $invoice->sgst === 0 ? null : [$sgst, $money($invoice->sgst)],
                $invoice->igst === 0 ? null : ['IGST', $money($invoice->igst)],
            ])),
            'total' => $money($invoice->total),
            'words' => $invoice->currency === 'INR' ? InWords::rupees($invoice->total) : $invoice->currency.' '.InWords::number(intdiv($invoice->total, 100)).($invoice->total % 100 > 0 ? sprintf(' and %02d/100', $invoice->total % 100) : '').' only',
            'inRupees' => $invoice->currency === 'INR' ? null : [
                'rate' => rtrim(rtrim(number_format($invoice->inr_rate_micros / 1_000_000, 6, '.', ''), '0'), '.'),
                'total' => Money::format($invoice->total_inr_paise, 'INR'),
            ],
        ];
    }

    public function pdf(Invoice $invoice): string
    {
        return $this->pdf->make('pdf.invoice', $this->data($invoice));
    }

    public function fileName(Invoice $invoice): string
    {
        return ucfirst(str_replace('_', '-', $invoice->kind)).'-'.str_replace('/', '-', $invoice->number ?? 'draft').'.pdf';
    }
}
