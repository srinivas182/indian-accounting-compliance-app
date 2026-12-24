<?php

declare(strict_types=1);

namespace App\Modules\Invoices\Actions;

use App\Modules\Companies\Models\Company;
use App\Modules\History\History;
use App\Modules\Invoices\Models\Customer;
use App\Modules\Invoices\Models\Invoice;
use App\Modules\Invoices\Models\InvoiceLine;
use App\Modules\Invoices\Support\SupplyRules;
use App\Modules\Settings\Settings;
use App\Support\Company\CompanyContext;
use App\Support\India\FiscalYear;
use App\Support\India\States;
use App\Support\Numbers\NumberSeries;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Gives the invoice its number and freezes it. After this, only a credit or debit note can correct it. */
final readonly class MakeFinal
{
    public function __construct(private SupplyRules $rules, private Settings $settings, private History $history, private CompanyContext $context, private SaveDraft $draft) {}

    /** @return list<string> what must be put right first */
    public function problems(Invoice $invoice): array
    {
        $company = Company::query()->findOrFail($this->context->requireCompanyId());
        $customer = Customer::query()->findOrFail($invoice->customer_id);
        $lines = InvoiceLine::query()->where('invoice_id', $invoice->id)->get();
        $problems = $this->rules->problems($company, $customer, $invoice->supply ?? $this->rules->decide($company, $customer, $invoice->dated), $lines->every(fn (InvoiceLine $l): bool => filled($l->sac)));

        if ($lines->isEmpty() || $invoice->total <= 0) {
            $problems[] = 'Add at least one line with an amount.';
        }

        if ($invoice->dated->isAfter(now('Asia/Kolkata')->endOfDay())) {
            $problems[] = 'The date cannot be in the future.';
        }

        $latest = Invoice::query()->final()->where('kind', $invoice->kind)->where('number', 'like', '%/'.FiscalYear::of($invoice->dated)->short().'/%')->max('dated');

        if (is_string($latest) && substr($latest, 0, 10) > $invoice->dated->toDateString()) {
            $problems[] = 'Your last one is dated '.date('j F Y', (int) strtotime($latest)).'. Use that date or a later one, so the numbers stay in order.';
        }

        if ($invoice->kind === 'credit_note' && $invoice->against !== null && $invoice->total > $invoice->against->total - $this->credited($invoice->against)) {
            $problems[] = 'The credit is more than what is left of the invoice.';
        }

        return $problems;
    }

    /** @throws DomainException with the first problem */
    public function handle(Invoice $invoice): Invoice
    {
        return DB::transaction(function () use ($invoice): Invoice {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ["invoices:{$this->context->requireCompanyId()}"]);
            $invoice = Invoice::query()->with('lines', 'customer', 'against')->lockForUpdate()->findOrFail($invoice->id);

            if ($invoice->isFinal()) {
                return $invoice;
            }

            // Settings may have changed since the draft was saved, such as a new LUT. Work it out again.
            $invoice = $this->draft->handle($invoice, [], array_values($invoice->lines->map(fn (InvoiceLine $l): array => [
                'description' => $l->description, 'sac' => $l->sac, 'quantity_thousandths' => $l->quantity_thousandths, 'unit' => $l->unit, 'rate' => $l->rate, 'gst_rate_hundredths' => $l->gst_rate_hundredths,
            ])->all()));
            $problems = $this->problems($invoice);

            if ($problems !== []) {
                throw new DomainException($problems[0]);
            }

            $year = FiscalYear::of($invoice->dated);
            [$series, $prefix] = match ($invoice->kind) {
                'credit_note' => ['credit_note', 'CN'],
                'debit_note' => ['debit_note', 'DN'],
                default => ['invoice', $this->settings->text('invoice_prefix')],
            };
            $first = $invoice->kind === 'invoice' ? max(1, $this->settings->int('invoice_first_number')) : 1;
            $number = NumberSeries::next($series, $year, $first);

            $invoice->update([
                'number' => sprintf('%s/%s/%04d', $prefix, $year->short(), $number),
                'status' => 'final',
                'shows' => $this->shows($invoice),
                'public_token' => Str::random(40),
                'final_at' => now(),
            ]);
            $this->history->record('invoice.final', $invoice, after: ['name' => $invoice->customer->name, 'number' => $invoice->number, 'amount' => $invoice->total, 'currency' => $invoice->currency]);

            return $invoice;
        });
    }

    private function credited(Invoice $against): int
    {
        return (int) Invoice::query()->final()->where('against_id', $against->id)->where('kind', 'credit_note')->sum('total');
    }

    /** @return array<string, mixed> everything printed that could change later */
    public function shows(Invoice $invoice): array
    {
        $company = Company::query()->findOrFail($this->context->requireCompanyId());
        $customer = $invoice->customer;
        $foreign = $customer->country !== 'IN';
        $bank = $invoice->currency === 'INR' ? ['bank_holder', 'bank_name', 'bank_account', 'bank_ifsc', 'upi_id'] : ['usd_holder', 'usd_bank', 'usd_account', 'usd_swift', 'usd_address'];

        return [
            'seller' => [...$company->only('name', 'address', 'gstin', 'pan'), 'state' => States::name($company->state_code), 'state_code' => $company->state_code, 'iec' => $foreign ? $this->settings->text('iec') : ''],
            'buyer' => [...$customer->only('name', 'address', 'gstin', 'country'), 'state' => States::name($customer->state_code), 'state_code' => $customer->state_code],
            'place_of_supply' => $foreign ? 'Outside India' : States::name($customer->state_code)." ({$customer->state_code})",
            'lut' => $invoice->supply !== null && in_array($invoice->supply->value, ['export_lut', 'sez_lut'], true) ? $this->settings->text('lut_number') : null,
            'sgst_name' => $this->rules->sgstName($company),
            'bank' => array_filter($this->settings->many($bank)),
            'signatory' => $this->settings->text('signatory'),
            'against' => $invoice->against === null ? null : ['number' => $invoice->against->number, 'dated' => $invoice->against->dated->format('j F Y')],
        ];
    }
}
