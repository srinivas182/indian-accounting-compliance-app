<?php

declare(strict_types=1);

namespace App\Modules\Bank\Actions;

use App\Modules\Bank\Models\BankLine;
use App\Modules\Bank\Models\BankMatch;
use App\Modules\Bank\Models\Statement;
use App\Modules\History\History;
use App\Modules\Months\Models\ClosedMonth;
use App\Modules\Months\MonthIsClosed;
use DomainException;
use Illuminate\Support\Facades\DB;

/** Takes back a wrong file. Only while no person has worked on its lines. */
final readonly class RemoveStatement
{
    public function __construct(private LinkLine $link, private History $history) {}

    public function handle(Statement $statement): void
    {
        DB::transaction(function () use ($statement): void {
            $lines = BankLine::query()->where('statement_id', $statement->id);
            $ids = (clone $lines)->select('id');
            $closed = ClosedMonth::query()->whereNull('opened_at')->whereBetween('month', [$statement->from_day?->copy()->startOfMonth(), $statement->to_day])->first();

            if ($closed !== null) {
                throw MonthIsClosed::on($closed->month);
            }

            if (BankMatch::query()->whereIn('bank_line_id', $ids)->whereNotNull('made_by')->exists() || (clone $lines)->where('sorted_by', 'person')->exists()) {
                throw new DomainException('You already worked on lines of this file, so it cannot be taken back.');
            }

            (clone $lines)->whereHas('matches')->get()->each(fn (BankLine $line) => $line->matches()->exists() ? $this->link->undo($line, null) : null);
            // Another file's line may point here from an ended match.
            BankMatch::query()->whereIn('bank_line_id', (clone $lines)->select('id'))->delete();
            $lines->delete();
            $this->history->record('statement.removed', $statement, after: ['name' => $statement->account->name, 'lines' => $statement->new_lines]);
            $statement->delete();
        });
    }
}
