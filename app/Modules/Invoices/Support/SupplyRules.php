<?php

declare(strict_types=1);

namespace App\Modules\Invoices\Support;

use App\Modules\Companies\Models\Company;
use App\Modules\Invoices\Enums\Supply;
use App\Modules\Invoices\Models\Customer;
use App\Modules\Settings\Settings;
use Carbon\CarbonInterface;

/** The GST rules for services, in one place. Fixed rules, never AI. The CA reviews this file before launch. */
final readonly class SupplyRules
{
    /** Union territories without their own assembly charge UTGST in place of SGST. */
    private const UTGST = ['04', '26', '31', '35', '38', '97'];

    public function __construct(private Settings $settings) {}

    public function decide(Company $company, Customer $customer, CarbonInterface $dated): Supply
    {
        $lut = $this->hasLut($dated);

        return match (true) {
            $company->gst_kind === 'none' => Supply::Plain,
            $company->gst_kind === 'composition' => Supply::BillOfSupply,
            $customer->country !== 'IN' => $lut ? Supply::ExportLut : Supply::ExportTax,
            $customer->is_sez => $lut ? Supply::SezLut : Supply::SezTax,
            $customer->state_code === $company->state_code => Supply::SameState,
            default => Supply::OtherState,
        };
    }

    /** The LUT must be valid on the date of the invoice, not today. */
    public function hasLut(CarbonInterface $dated): bool
    {
        $day = $dated->toDateString();

        return $this->settings->text('lut_number') !== '' && $this->settings->text('lut_from') !== '' && $this->settings->text('lut_from') <= $day && $day <= $this->settings->text('lut_until');
    }

    /**
     * What stops this invoice from being made final. Empty when all is right.
     *
     * @return list<string>
     */
    public function problems(Company $company, Customer $customer, Supply $supply, bool $hasCodes): array
    {
        $problems = [];
        $gst = $company->gst_kind !== 'none';

        if (blank($company->address)) {
            $problems[] = 'Add your company address in Settings. It must be on every invoice.';
        }

        if (blank($customer->address)) {
            $problems[] = "Add the address of {$customer->name}.";
        }

        if ($gst && ! $hasCodes) {
            $problems[] = 'Every line needs a service code (SAC).';
        }

        if ($company->gst_kind === 'composition' && ($customer->country !== 'IN' || $customer->state_code !== $company->state_code)) {
            $problems[] = 'The composition scheme does not allow sales outside your state. Ask your CA.';
        }

        if ($customer->is_sez && blank($customer->gstin)) {
            $problems[] = "Add the GST number of {$customer->name}. An SEZ customer always has one.";
        }

        // Above ₹5 crore, an invoice to a business or for export is valid only with a number from the government portal.
        if ($gst && $this->settings->on('turnover_above_5cr') && ($customer->gstin !== null || $customer->country !== 'IN')) {
            $problems[] = 'Your turnover needs e-invoicing, and this app cannot do that yet. Make this invoice on the e-invoice portal.';
        }

        return $problems;
    }

    public function sgstName(Company $company): string
    {
        return in_array($company->state_code, self::UTGST, true) ? 'UTGST' : 'SGST';
    }
}
