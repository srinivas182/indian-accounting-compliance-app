<?php

declare(strict_types=1);

namespace App\Modules\Invoices\Actions;

use App\Modules\History\History;
use App\Modules\Invoices\Models\Invoice;
use App\Modules\Invoices\Models\Receipt;
use App\Support\Company\CompanyContext;
use App\Support\Money\Money;
use DomainException;
use Illuminate\Support\Facades\DB;

final readonly class RecordReceipt
{
    public function __construct(private History $history, private CompanyContext $context) {}

    /**
     * In rupees: what came, plus tax the customer cut, plus charges, settles the invoice.
     * In a foreign currency the person says how much of the invoice was paid. What is left over is exchange gain or loss.
     *
     * @throws DomainException with words that can be shown to the person
     */
    public function handle(Invoice $invoice, string $dated, int $receivedPaise, int $tdsPaise = 0, int $chargesPaise = 0, ?int $settles = null, ?string $reference = null): Receipt
    {
        return DB::transaction(function () use ($invoice, $dated, $receivedPaise, $tdsPaise, $chargesPaise, $settles, $reference): Receipt {
            $invoice = Invoice::query()->with('customer')->lockForUpdate()->findOrFail($invoice->id);

            if (! $invoice->isFinal() || $invoice->kind !== 'invoice') {
                throw new DomainException('Money can be added only to a final invoice.');
            }

            $rupees = $receivedPaise + $tdsPaise + $chargesPaise;
            $settles = $invoice->currency === 'INR' ? $rupees : (int) $settles;
            $left = $invoice->leftToPay();

            if ($settles <= 0) {
                throw new DomainException('Enter the amount that came.');
            }

            if ($settles > $left) {
                throw new DomainException($left <= 0 ? 'This invoice is paid already.' : 'Only '.Money::format($left, $invoice->currency).' is left to pay on this invoice.');
            }

            $receipt = Receipt::create([
                'invoice_id' => $invoice->id,
                'dated' => $dated,
                'settles' => $settles,
                'received_paise' => $receivedPaise,
                'tds_paise' => $tdsPaise,
                'charges_paise' => $chargesPaise,
                'exchange_paise' => $rupees - Money::share($settles, $invoice->inr_rate_micros, 1_000_000),
                'reference' => $reference,
                'recorded_by' => $this->context->userId(),
            ]);
            $this->history->record('receipt.added', $receipt, after: ['name' => $invoice->customer->name, 'number' => $invoice->number, 'amount_paise' => $receivedPaise]);

            return $receipt;
        });
    }
}
