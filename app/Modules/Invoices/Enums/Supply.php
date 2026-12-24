<?php

declare(strict_types=1);

namespace App\Modules\Invoices\Enums;

/** What kind of sale it is for GST. It decides the title, the tax and the words on the invoice. */
enum Supply: string
{
    case SameState = 'same_state';
    case OtherState = 'other_state';
    case ExportLut = 'export_lut';
    case ExportTax = 'export_tax';
    case SezLut = 'sez_lut';
    case SezTax = 'sez_tax';
    case BillOfSupply = 'bill_of_supply';
    case Plain = 'plain';

    public function title(): string
    {
        return match ($this) {
            self::BillOfSupply => 'Bill of supply',
            self::Plain => 'Invoice',
            self::ExportLut, self::ExportTax => 'Export invoice',
            default => 'Tax invoice',
        };
    }

    public function hasTax(): bool
    {
        return in_array($this, [self::SameState, self::OtherState, self::ExportTax, self::SezTax], true);
    }

    /** Required words from CGST Rules 46 and 49. The CA confirms them before launch. */
    public function wording(): ?string
    {
        return match ($this) {
            self::ExportLut, self::SezLut => 'SUPPLY MEANT FOR EXPORT/SUPPLY TO SEZ UNIT OR SEZ DEVELOPER FOR AUTHORISED OPERATIONS UNDER BOND OR LETTER OF UNDERTAKING WITHOUT PAYMENT OF INTEGRATED TAX',
            self::ExportTax, self::SezTax => 'SUPPLY MEANT FOR EXPORT/SUPPLY TO SEZ UNIT OR SEZ DEVELOPER FOR AUTHORISED OPERATIONS ON PAYMENT OF INTEGRATED TAX',
            self::BillOfSupply => 'Composition taxable person, not eligible to collect tax on supplies',
            default => null,
        };
    }

    /** For the owner, in plain words. */
    public function explain(): string
    {
        return match ($this) {
            self::SameState => 'Same state: CGST and SGST',
            self::OtherState => 'Another state: IGST',
            self::ExportLut => 'Export with your LUT: no GST is charged',
            self::ExportTax => 'Export without a valid LUT: IGST is charged',
            self::SezLut => 'SEZ customer with your LUT: no GST is charged',
            self::SezTax => 'SEZ customer without a valid LUT: IGST is charged',
            self::BillOfSupply => 'Composition scheme: no GST is charged',
            self::Plain => 'You have no GST number: no GST is charged',
        };
    }
}
