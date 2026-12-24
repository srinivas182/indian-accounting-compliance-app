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
        ];
    }
}
