<?php

declare(strict_types=1);

namespace App\Modules\Settings;

use App\Modules\Settings\Models\CompanySetting;
use DateTimeInterface;

/** Reads and writes the settings of the open company. Every setting has a safe starting value here. */
final class Settings
{
    public const DEFAULTS = [
        'approval_limit_paise' => 100_000,
        'backup_approver' => true,
        'voucher_always' => false,
        'invoice_prefix' => 'INV',
        'invoice_first_number' => 1,
        'payment_terms_days' => 15,
        'invoice_reminders' => false,
        'turnover_above_5cr' => false,
        'gst_quarterly' => false,
        'cuts_tds' => false,
        'has_pf_esi' => false,
        'pays_advance_tax' => false,
        'daily_note' => true,
    ];

    /** The value now, or the value on an earlier day. */
    public function get(string $key, ?DateTimeInterface $at = null): mixed
    {
        $saved = CompanySetting::query()->where('key', $key)
            ->when($at, fn ($query, DateTimeInterface $at) => $query->where('starts_at', '<=', $at->format('Y-m-d H:i:s.uP')))
            ->orderByDesc('starts_at')->orderByDesc('id')->first();

        return $saved === null ? (self::DEFAULTS[$key] ?? null) : $saved->value;
    }

    public function int(string $key, ?DateTimeInterface $at = null): int
    {
        $value = $this->get($key, $at);

        return is_numeric($value) ? (int) $value : 0;
    }

    public function text(string $key): string
    {
        $value = $this->get($key);

        return is_scalar($value) ? (string) $value : '';
    }

    public function on(string $key): bool
    {
        return (bool) $this->get($key);
    }

    /**
     * @param  list<string>  $keys
     * @return array<string, mixed>
     */
    public function many(array $keys): array
    {
        return array_combine($keys, array_map(fn (string $key): mixed => $this->get($key), $keys));
    }

    public function put(string $key, mixed $value): void
    {
        CompanySetting::create(['key' => $key, 'value' => $value, 'starts_at' => now()]);
    }
}
