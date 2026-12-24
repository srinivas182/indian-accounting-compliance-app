<?php

declare(strict_types=1);

namespace App\Modules\History;

use App\Modules\History\Models\HistoryEntry;
use App\Modules\Settings\SettingsPages;
use App\Support\Money\Money;
use App\Support\Money\Rupees;

/** Turns one line of history into words an owner understands. */
final class HistoryWords
{
    private const PERMISSIONS = ['see_profit' => 'see profit', 'see_salaries' => 'see salaries', 'download_pack' => 'download the pack'];

    /** @return array{text: string, before: string|null} */
    public function for(HistoryEntry $entry): array
    {
        $before = $entry->before ?? [];
        $after = $entry->after ?? [];
        $name = $this->text($after['name'] ?? $before['name'] ?? '');

        return match ($entry->action) {
            'company.created' => ['text' => "created {$name}", 'before' => null],
            'person.invited' => ['text' => "invited {$name} as {$this->text($after['role'] ?? '')}", 'before' => null],
            'person.joined' => ['text' => "joined as {$this->text($after['role'] ?? '')}", 'before' => null],
            'person.removed' => ['text' => "removed {$name}", 'before' => null],
            'person.changed' => ['text' => "changed what {$name} can do: ".$this->person($after), 'before' => $this->person($before)],
            'preview.started' => ['text' => "looked at the app as {$name}", 'before' => null],
            'signed.in' => ['text' => 'signed in with '.$this->text($after['device'] ?? 'a device'), 'before' => null],
            'settings.changed' => ['text' => 'changed '.$this->settings($after), 'before' => $this->settings($before)],
            'expense.added' => ['text' => 'added '.$this->money($after)." to {$name}", 'before' => null],
            'expense.changed' => ['text' => 'changed the expense to '.$this->expense($after), 'before' => $this->expense($before)],
            'expense.approved' => ['text' => 'approved '.$this->money($after)." to {$name}", 'before' => null],
            'expense.rejected' => ['text' => 'did not approve '.$this->money($after)." to {$name}: ".$this->text($after['note'] ?? ''), 'before' => null],
            'expense.no_bill' => ['text' => 'said there is no bill for '.$this->money($after)." to {$name}: ".$this->text($after['note'] ?? ''), 'before' => null],
            'voucher.made' => ['text' => 'got voucher '.$this->text($after['number'] ?? '').' for '.$this->money($after)." to {$name}", 'before' => null],
            'payback.made' => ['text' => 'paid back '.$this->money($after)." to {$name}, slip ".$this->text($after['number'] ?? ''), 'before' => null],
            'payback.cancelled' => ['text' => 'cancelled the pay-back of '.$this->money($after)." to {$name}", 'before' => null],
            'advance.given' => ['text' => "gave {$name} ".$this->money($after).' in advance', 'before' => null],
            'advance.returned' => ['text' => 'got '.$this->money($after)." back from {$name}", 'before' => null],
            'advance.cancelled' => ['text' => 'cancelled the advance of '.$this->money($after)." for {$name}", 'before' => null],
            'account.added' => ['text' => "added the account {$name}", 'before' => null],
            'statement.added' => ['text' => "added a statement of {$name}, ".$this->text($after['lines'] ?? 0).' new lines', 'before' => null],
            'statement.removed' => ['text' => "took back a statement of {$name}", 'before' => null],
            'bank.matched' => ['text' => 'matched the payment of '.$this->money($after).", {$name}", 'before' => null],
            'bank.unmatched' => ['text' => 'undid the match of '.$this->money($after).", {$name}", 'before' => null],
            'bank.explained' => ['text' => 'said that '.$this->money($after).", {$name}, is: ".$this->text($after['means'] ?? ''), 'before' => null],
            'question.asked' => ['text' => "asked {$name} about ".$this->text($after['about'] ?? ''), 'before' => null],
            'question.closed' => ['text' => 'closed the question about '.$this->text($after['about'] ?? ''), 'before' => null],
            'month.closed' => ['text' => "closed {$name}".(isset($after['note']) ? ': '.$this->text($after['note']) : ''), 'before' => null],
            'month.opened' => ['text' => "opened {$name} again: ".$this->text($after['note'] ?? ''), 'before' => null],
            'month.ready' => ['text' => "told the CA that {$name} is ready", 'before' => null],
            'pack.made' => ['text' => "made the pack: {$name}", 'before' => null],
            'pack.downloaded' => ['text' => "downloaded the pack: {$name}", 'before' => null],
            'tax.done' => ['text' => "marked as done: {$name}", 'before' => null],
            'tax.undone' => ['text' => "opened again: {$name}", 'before' => null],
            'plan.paid' => ['text' => 'paid '.$this->money($after)." for the plan {$name}, until ".$this->text($after['until'] ?? ''), 'before' => null],
            'plan.changed' => ['text' => "changed the plan to {$name}, ".(($after['until'] ?? '') === 'no end' ? 'without an end' : 'until '.$this->text($after['until'] ?? '')), 'before' => null],
            'expense.split' => ['text' => 'split '.$this->money($after)." to {$name} into ".$this->text($after['parts'] ?? '').' parts', 'before' => null],
            'expense.paid' => ['text' => 'paid '.$this->money($after)." to {$name}", 'before' => null],
            'salary.added' => ['text' => "added the salary sheet of {$name}", 'before' => null],
            'fira.added' => ['text' => 'added the bank certificate for '.$this->text($after['number'] ?? ''), 'before' => null],
            'invoice.final' => ['text' => 'made '.$this->text($after['number'] ?? '')." for {$name}, ".Money::format(is_int($after['amount'] ?? null) ? $after['amount'] : 0, $this->text($after['currency'] ?? 'INR')), 'before' => null],
            'receipt.added' => ['text' => 'added '.$this->money($after)." from {$name} for ".$this->text($after['number'] ?? ''), 'before' => null],
            'receipt.cancelled' => ['text' => 'removed '.$this->money($after)." from {$name} for ".$this->text($after['number'] ?? ''), 'before' => null],
            'customer.added' => ['text' => "added the customer {$name}", 'before' => null],
            'customer.changed' => ['text' => "changed the customer {$name}", 'before' => null],
            'expense.bill_added' => ['text' => 'added the bill for '.$this->money($after)." to {$name}", 'before' => null],
            'expense.cancelled' => ['text' => 'cancelled '.$this->money($after)." to {$name}", 'before' => null],
            'expense.restored' => ['text' => 'brought back '.$this->money($after)." to {$name}", 'before' => null],
            'category.added' => ['text' => "added the category {$name}", 'before' => null],
            'category.changed' => ['text' => "changed the category to {$name}".(($after['hidden'] ?? false) ? ', hidden' : ''), 'before' => $this->text($before['name'] ?? '').(($before['hidden'] ?? false) ? ', hidden' : '')],
            default => ['text' => trim(str_replace(['.', '_'], ' ', $entry->action).' '.$name), 'before' => null],
        };
    }

    /** @param array<string, mixed> $state */
    private function person(array $state): string
    {
        $words = [$this->text($state['role'] ?? '')];

        foreach ((array) ($state['allowed'] ?? []) as $permission) {
            $words[] = 'can '.(self::PERMISSIONS[$this->text($permission)] ?? $this->text($permission));
        }

        $limit = $state['approve_limit_paise'] ?? 0;

        if (is_int($limit) && $limit > 0) {
            $words[] = 'can approve up to '.Rupees::format($limit);
        }

        return implode(', ', $words);
    }

    /** @param array<string, mixed> $state */
    private function money(array $state): string
    {
        return is_int($state['amount_paise'] ?? null) ? Rupees::format($state['amount_paise']) : '';
    }

    /** @param array<string, mixed> $state */
    private function expense(array $state): string
    {
        return implode(', ', array_filter([$this->money($state), $this->text($state['name'] ?? ''), $this->text($state['category'] ?? ''), $this->text($state['spent_on'] ?? '')]));
    }

    /** @param array<string, mixed> $state */
    private function settings(array $state): string
    {
        $page = SettingsPages::all()[$this->text($state['page'] ?? '')] ?? null;
        $words = [];

        foreach ((array) ($state['values'] ?? []) as $key => $value) {
            $field = array_find($page['fields'] ?? [], fn (array $f): bool => $f['key'] === $key);
            $words[] = ($field['label'] ?? $key).': '.match (true) {
                $value === null || $value === '' => 'empty',
                is_bool($value) => $value ? 'on' : 'off',
                ($field['kind'] ?? '') === 'account' => 'number ending '.substr($this->text($value), -4),
                ($field['kind'] ?? '') === 'money' && is_int($value) => Rupees::format($value),
                ($field['kind'] ?? '') === 'list' => array_find($field['options'] ?? [], fn (array $o): bool => $o['value'] === $value)['label'] ?? $this->text($value),
                default => $this->text($value),
            };
        }

        return implode(', ', $words);
    }

    private function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
