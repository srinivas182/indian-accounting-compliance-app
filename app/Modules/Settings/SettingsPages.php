<?php

declare(strict_types=1);

namespace App\Modules\Settings;

use App\Support\India\States;
use Illuminate\Validation\Rule;

/**
 * The settings pages. A new setting needs one line here and nothing else:
 * the form, the checks, history and undo all work from this list.
 */
final class SettingsPages
{
    /**
     * "table" says where it is kept: on the company itself, or in dated settings.
     *
     * @return array<string, array{title: string, note: string, table: 'company'|'settings', fields: list<array{key: string, label: string, kind: string, rules: list<mixed>, help?: string, options?: list<array{value: string, label: string}>}>}>
     */
    public static function all(): array
    {
        return [
            'company' => ['title' => 'Company', 'note' => 'Name, address, PAN', 'table' => 'company', 'fields' => [
                ['key' => 'name', 'label' => 'Company name', 'kind' => 'text', 'rules' => ['required', 'string', 'max:160']],
                ['key' => 'address', 'label' => 'Address', 'kind' => 'text', 'rules' => ['nullable', 'string', 'max:500'], 'help' => 'Shown on invoices and vouchers'],
                ['key' => 'pan', 'label' => 'PAN', 'kind' => 'text', 'rules' => ['nullable', 'string', 'regex:/^[A-Z]{5}\d{4}[A-Z]$/']],
                ['key' => 'state_code', 'label' => 'State', 'kind' => 'list', 'rules' => ['required', Rule::in(array_column(States::options(), 'value'))], 'options' => States::options()],
            ]],
            'approvals' => ['title' => 'Approvals', 'note' => 'What you want to approve yourself', 'table' => 'settings', 'fields' => [
                ['key' => 'approval_limit_paise', 'label' => 'Ask me above', 'kind' => 'money', 'rules' => ['required', 'integer', 'min:0', 'max:1000000000'], 'help' => 'Smaller expenses are saved at once. You see them in the daily summary.'],
                ['key' => 'backup_approver', 'label' => 'Use a backup when I do not reply', 'kind' => 'switch', 'rules' => ['required', 'boolean'], 'help' => 'After one day it goes to an accountant, up to the limit you gave them.'],
                ['key' => 'voucher_always', 'label' => 'Make a voucher also when there is a bill', 'kind' => 'switch', 'rules' => ['required', 'boolean'], 'help' => 'Only if your CA wants a voucher for every payment.'],
            ]],
            'taxes' => ['title' => 'Taxes', 'note' => 'Which last days we remind you of', 'table' => 'settings', 'fields' => [
                ['key' => 'gst_quarterly', 'label' => 'We send GST returns every quarter', 'kind' => 'switch', 'rules' => ['required', 'boolean'], 'help' => 'The QRMP scheme. Leave it off if you send them every month.'],
                ['key' => 'cuts_tds', 'label' => 'We cut TDS from payments', 'kind' => 'switch', 'rules' => ['required', 'boolean'], 'help' => 'From salaries, rent, freelancers or contractors'],
                ['key' => 'has_pf_esi', 'label' => 'We pay PF or ESI', 'kind' => 'switch', 'rules' => ['required', 'boolean']],
                ['key' => 'pays_advance_tax', 'label' => 'We pay advance income tax', 'kind' => 'switch', 'rules' => ['required', 'boolean'], 'help' => 'Not sure? Ask your CA.'],
            ]],
            'messages' => ['title' => 'Messages', 'note' => 'What we send, and when', 'table' => 'settings', 'fields' => [
                ['key' => 'daily_note', 'label' => 'One message each morning', 'kind' => 'switch', 'rules' => ['required', 'boolean'], 'help' => 'Each person gets what waits for them. Nobody gets it when nothing waits.'],
            ]],
            'invoices' => ['title' => 'Invoices', 'note' => 'Numbers, payment days, signature', 'table' => 'settings', 'fields' => [
                ['key' => 'invoice_prefix', 'label' => 'Number starts with', 'kind' => 'text', 'rules' => ['required', 'string', 'regex:/^[A-Z0-9]{1,5}$/', 'not_in:CN,DN'], 'help' => 'Up to 5 letters. INV gives INV/26-27/0001'],
                ['key' => 'invoice_first_number', 'label' => 'Next number, if you start mid-year', 'kind' => 'number', 'rules' => ['required', 'integer', 'min:1', 'max:9999'], 'help' => 'If your last one was 41, enter 42'],
                ['key' => 'payment_terms_days', 'label' => 'Days to pay', 'kind' => 'number', 'rules' => ['required', 'integer', 'min:0', 'max:365']],
                ['key' => 'signatory', 'label' => 'Who signs', 'kind' => 'text', 'rules' => ['nullable', 'string', 'max:80']],
                ['key' => 'invoice_notes', 'label' => 'A note on every invoice', 'kind' => 'text', 'rules' => ['nullable', 'string', 'max:500']],
                ['key' => 'invoice_reminders', 'label' => 'Remind customers by email', 'kind' => 'switch', 'rules' => ['required', 'boolean'], 'help' => 'On the last day to pay, and 3, 7 and 15 days after'],
                ['key' => 'turnover_above_5cr', 'label' => 'Our turnover crossed ₹5 crore in a year since 2017-18', 'kind' => 'switch', 'rules' => ['required', 'boolean'], 'help' => 'Then e-invoicing is compulsory for business and export sales'],
            ]],
            'bank' => ['title' => 'Bank details', 'note' => 'Printed on rupee invoices', 'table' => 'settings', 'fields' => [
                ['key' => 'bank_holder', 'label' => 'Account name', 'kind' => 'text', 'rules' => ['nullable', 'string', 'max:120']],
                ['key' => 'bank_name', 'label' => 'Bank and branch', 'kind' => 'text', 'rules' => ['nullable', 'string', 'max:120']],
                ['key' => 'bank_account', 'label' => 'Account number', 'kind' => 'account', 'rules' => ['nullable', 'string', 'regex:/^\d{6,18}$/']],
                ['key' => 'bank_ifsc', 'label' => 'IFSC', 'kind' => 'text', 'rules' => ['nullable', 'string', 'regex:/^[A-Z]{4}0[A-Z0-9]{6}$/']],
                ['key' => 'upi_id', 'label' => 'UPI ID', 'kind' => 'text', 'rules' => ['nullable', 'string', 'regex:/^[\w.\-]{2,}@[A-Za-z]{2,}$/']],
            ]],
            'exports' => ['title' => 'Exports', 'note' => 'LUT, IEC and account for foreign money', 'table' => 'settings', 'fields' => [
                ['key' => 'lut_number', 'label' => 'LUT number (ARN)', 'kind' => 'text', 'rules' => ['nullable', 'required_with:lut_from,lut_until', 'string', 'max:30'], 'help' => 'With a valid LUT you charge no GST on exports. It is new each April.'],
                ['key' => 'lut_from', 'label' => 'Valid from', 'kind' => 'date', 'rules' => ['nullable', 'required_with:lut_number', 'date_format:Y-m-d']],
                ['key' => 'lut_until', 'label' => 'Valid until', 'kind' => 'date', 'rules' => ['nullable', 'required_with:lut_number', 'date_format:Y-m-d', 'after:lut_from']],
                ['key' => 'iec', 'label' => 'IEC, if you have one', 'kind' => 'text', 'rules' => ['nullable', 'string', 'max:10']],
                ['key' => 'usd_holder', 'label' => 'Account name', 'kind' => 'text', 'rules' => ['nullable', 'string', 'max:120']],
                ['key' => 'usd_bank', 'label' => 'Bank', 'kind' => 'text', 'rules' => ['nullable', 'string', 'max:120']],
                ['key' => 'usd_account', 'label' => 'Account number', 'kind' => 'account', 'rules' => ['nullable', 'string', 'max:34']],
                ['key' => 'usd_swift', 'label' => 'SWIFT code', 'kind' => 'text', 'rules' => ['nullable', 'string', 'regex:/^[A-Z0-9]{8}([A-Z0-9]{3})?$/']],
                ['key' => 'usd_address', 'label' => 'Bank address', 'kind' => 'text', 'rules' => ['nullable', 'string', 'max:200']],
            ]],
        ];
    }
}
