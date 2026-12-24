<?php

declare(strict_types=1);

namespace App\Modules\Invoices\Actions;

use App\Modules\Companies\Models\Company;
use App\Modules\Invoices\Models\Customer;
use App\Modules\Invoices\Models\Invoice;
use App\Modules\Invoices\Models\InvoiceLine;
use App\Modules\Invoices\Support\SupplyRules;
use App\Modules\Invoices\Support\TaxMaths;
use App\Support\Company\CompanyContext;
use App\Support\Money\Money;
use Illuminate\Support\Facades\DB;
use LogicException;

/** Saves a draft and works out its tax. A draft has no number and can still change or be thrown away. */
final readonly class SaveDraft
{
    public function __construct(private SupplyRules $rules, private CompanyContext $context) {}

    /**
     * @param  array<string, mixed>  $details
     * @param  list<array{description: string, sac?: string|null, quantity_thousandths: int, unit?: string|null, rate: int, gst_rate_hundredths: int}>  $lines
     */
    public function handle(Invoice $invoice, array $details, array $lines): Invoice
    {
        if ($invoice->isFinal()) {
            throw new LogicException('A final invoice cannot be changed.');
        }

        return DB::transaction(function () use ($invoice, $details, $lines): Invoice {
            $invoice->fill($details);
            $company = Company::query()->findOrFail($this->context->requireCompanyId());
            $customer = Customer::query()->findOrFail($invoice->customer_id);
            // A note follows the kind of the invoice it corrects, even if the LUT or address changed since.
            $supply = $invoice->against_id === null ? $this->rules->decide($company, $customer, $invoice->dated) : Invoice::query()->findOrFail($invoice->against_id)->supply;

            if ($supply === null) {
                throw new LogicException('The kind of sale is not known.');
            }

            $sum = ['net' => 0, 'cgst' => 0, 'sgst' => 0, 'igst' => 0];
            $rows = [];

            foreach ($lines as $place => $line) {
                $line['gst_rate_hundredths'] = $supply->hasTax() ? $line['gst_rate_hundredths'] : 0;
                $tax = TaxMaths::line($supply, $line['quantity_thousandths'], $line['rate'], $line['gst_rate_hundredths']);
                $rows[] = [...$line, ...$tax, 'position' => $place];

                foreach ($tax as $part => $amount) {
                    $sum[$part] += $amount;
                }
            }

            $total = array_sum($sum);
            $invoice->fill([...$sum, 'supply' => $supply, 'total' => $total, 'total_inr_paise' => Money::share($total, $invoice->inr_rate_micros, 1_000_000)]);
            $invoice->save();
            InvoiceLine::query()->where('invoice_id', $invoice->id)->delete();

            foreach ($rows as $row) {
                InvoiceLine::create([...$row, 'invoice_id' => $invoice->id]);
            }

            return $invoice->load('lines', 'customer');
        });
    }
}
