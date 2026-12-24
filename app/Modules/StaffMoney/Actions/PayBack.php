<?php

declare(strict_types=1);

namespace App\Modules\StaffMoney\Actions;

use App\Modules\Bank\Models\BankLine;
use App\Modules\History\History;
use App\Modules\Identity\Models\User;
use App\Modules\StaffMoney\Balance;
use App\Modules\StaffMoney\Models\Payback as PaybackRecord;
use App\Modules\StaffMoney\Models\PaybackItem;
use App\Support\Company\CompanyContext;
use App\Support\India\FiscalYear;
use App\Support\Messages\Message;
use App\Support\Messages\Messenger;
use App\Support\Money\Rupees;
use App\Support\Numbers\NumberSeries;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final readonly class PayBack
{
    public function __construct(private History $history, private Messenger $messenger, private CompanyContext $context) {}

    /**
     * Cash the person already holds is used first. Then the payment covers the oldest expenses. A part payment leaves the rest owed.
     *
     * @throws DomainException with words that can be shown to the person
     */
    public function handle(User $to, int $paidPaise, string $dated, ?string $how, ?string $reference): PaybackRecord
    {
        return DB::transaction(function () use ($to, $paidPaise, $dated, $how, $reference): PaybackRecord {
            // Two people paying the same person at the same moment wait for each other.
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ["payback:{$this->context->requireCompanyId()}:{$to->id}"]);
            $balance = Balance::of($to->id);
            $due = $balance->duePaise();

            if ($paidPaise > max(0, $due)) {
                throw new DomainException($due > 0 ? 'This is more than '.Rupees::format($due).', the amount you owe.' : "You owe {$to->name} nothing now.");
            }

            $fromAdvance = $balance->advanceLeftPaise >= 0
                ? min($balance->advanceLeftPaise, $balance->owedPaise)
                : -min($paidPaise, -$balance->advanceLeftPaise);
            $total = $paidPaise + $fromAdvance;
            $ids = array_map(fn (array $o): string => $o['expense']->id, $balance->open);

            // The company's bank shows the same payment. Someone must look first, so nobody is paid twice.
            if (BankLine::query()->open()->whereIn('maybe->id', $ids)->exists()) {
                throw new DomainException('One of these expenses may have been paid by the company already. Answer it under Bank and cards first.');
            }

            if ($paidPaise === 0 && $total === 0) {
                throw new DomainException('Enter the amount you paid.');
            }

            $year = FiscalYear::of(Carbon::parse($dated));
            $payback = PaybackRecord::create([
                'user_id' => $to->id,
                'number' => sprintf('PB/%s/%04d', $year->short(), NumberSeries::next('payback', $year)),
                'dated' => $dated,
                'total_paise' => $total,
                'from_advance_paise' => $fromAdvance,
                'paid_paise' => $paidPaise,
                'paid_how' => $paidPaise > 0 ? $how : null,
                'reference' => $reference,
                'recorded_by' => $this->context->userId(),
            ]);

            foreach ($balance->open as ['expense' => $expense, 'left' => $left]) {
                $part = min($left, $total);

                if ($part <= 0) {
                    break;
                }

                PaybackItem::create(['payback_id' => $payback->id, 'expense_id' => $expense->id, 'amount_paise' => $part]);
                $total -= $part;
            }

            $this->history->record('payback.made', $payback, after: ['name' => $to->name, 'amount_paise' => $paidPaise, 'number' => $payback->number]);

            if ($paidPaise > 0) {
                $this->messenger->toPerson($to, new Message(
                    template: 'update',
                    title: Rupees::format($paidPaise).' paid back to you',
                    lines: ["Slip {$payback->number}.", ...($reference === null ? [] : ["Reference: {$reference}."])],
                    button: 'See what it covers',
                    url: route('staff-money.person', [$this->context->requireCompanyId(), $to->id]),
                ));
            }

            return $payback;
        });
    }
}
