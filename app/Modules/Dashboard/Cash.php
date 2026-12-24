<?php

declare(strict_types=1);

namespace App\Modules\Dashboard;

use App\Modules\Bank\Models\BankLine;
use App\Modules\Bank\Models\MoneyAccount;
use App\Modules\Bank\Models\Statement;
use Carbon\CarbonImmutable;

/** What the last statements say. */
final class Cash
{
    /** @return array{bankPaise: int|null, cardPaise: int, upTo: string|null} the bank total is null when no statement shows a balance */
    public function now(): array
    {
        $bank = null;
        $card = 0;
        $upTo = null;

        foreach (MoneyAccount::query()->whereNull('closed_at')->get() as $account) {
            $last = Statement::query()->where('account_id', $account->id)->where('status', 'added')->whereNotNull('closing_paise')->orderByDesc('to_day')->first();

            if ($last === null) {
                continue;
            }

            if ($account->isCard()) {
                $card -= min(0, (int) $last->closing_paise);
            } else {
                $bank = ($bank ?? 0) + (int) $last->closing_paise;
                // The oldest one: the total is only as fresh as that.
                $upTo = $upTo === null ? $last->to_day?->toDateString() : min($upTo, (string) $last->to_day?->toDateString());
            }
        }

        return ['bankPaise' => $bank, 'cardPaise' => $card, 'upTo' => $upTo];
    }

    /**
     * Lines nobody has explained yet. They are not in the profit.
     *
     * @return array{out: int, in: int, count: int}
     */
    public function unexplained(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $row = BankLine::query()->open()->whereBetween('dated', [$from->toDateString(), $to->toDateString()])
            ->selectRaw('coalesce(sum(case when amount_paise < 0 then -amount_paise end), 0) as gone, coalesce(sum(case when amount_paise > 0 then amount_paise end), 0) as came, count(*) as lines')->toBase()->first();

        return ['out' => (int) ($row->gone ?? 0), 'in' => (int) ($row->came ?? 0), 'count' => (int) ($row->lines ?? 0)];
    }
}
