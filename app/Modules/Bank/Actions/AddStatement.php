<?php

declare(strict_types=1);

namespace App\Modules\Bank\Actions;

use App\Modules\Bank\Matching\LineSorter;
use App\Modules\Bank\Matching\Matcher;
use App\Modules\Bank\Models\BankLine;
use App\Modules\Bank\Models\Statement;
use App\Modules\Bank\Reading\ReadStatement;
use App\Modules\History\History;
use DomainException;
use Illuminate\Support\Facades\DB;

/** Saves the lines of a checked file, sorts them and matches what is clear. Lines that are there already are not added twice. */
final readonly class AddStatement
{
    public function __construct(private LineSorter $sorter, private Matcher $matcher, private History $history) {}

    public function handle(Statement $statement, ReadStatement $read, ?int $closingPaise = null): Statement
    {
        $new = DB::transaction(function () use ($statement, $read, $closingPaise): array {
            $statement = Statement::query()->lockForUpdate()->findOrFail($statement->id);

            if ($statement->status !== 'checking' || ! $read->isReadable()) {
                throw new DomainException('This file was added already.');
            }

            DB::select('select pg_advisory_xact_lock(hashtext(?))', ["statement:{$statement->account_id}"]);
            $seen = [];
            $prints = [];

            foreach ($read->rows as $row) {
                // Two equal payments on one day are two payments: they get number 1 and 2.
                $key = implode('|', [$row->dated, $row->amountPaise, preg_replace('/\W+/', '', mb_strtolower($row->words)), $row->balancePaise ?? '']);
                $seen[$key] = ($seen[$key] ?? 0) + 1;
                $prints[] = hash('sha256', $key.'|'.$seen[$key]);
            }

            $there = array_flip(array_merge(...array_map(fn (array $part): array => BankLine::query()->where('account_id', $statement->account_id)->whereIn('fingerprint', $part)->pluck('fingerprint')->all(), array_chunk($prints, 1000))));
            $new = [];

            foreach ($read->rows as $place => $row) {
                if (isset($there[$prints[$place]])) {
                    continue;
                }

                $line = new BankLine([
                    'account_id' => $statement->account_id, 'statement_id' => $statement->id, 'dated' => $row->dated, 'position' => $place, 'words' => $row->words,
                    'reference' => $row->reference, 'amount_paise' => $row->amountPaise, 'balance_paise' => $row->balancePaise, 'fingerprint' => $prints[$place],
                ]);
                $this->sorter->sort($line);
                $line->state = $this->sorter->needsNothing($line) ? 'done' : 'open';
                $line->save();
                $new[] = $line;
            }

            $statement->account->update(['columns' => $read->columns]);
            $statement->update([
                'status' => 'added', 'from_day' => $read->rows[0]->dated, 'to_day' => $read->rows[count($read->rows) - 1]->dated,
                'opening_paise' => $read->openingPaise(), 'closing_paise' => $read->closingPaise() ?? $closingPaise, 'balances' => $read->balances, 'new_lines' => count($new),
            ]);
            $this->history->record('statement.added', $statement, after: ['name' => $statement->account->name, 'lines' => count($new)]);

            return $new;
        });

        // After all lines are in, so two sides of a transfer can find each other.
        foreach ($new as $line) {
            $line->refresh();
            // A transfer between own accounts is finished, but its other half may be here now.
            $line->state === 'done' && $line->means?->value === 'transfer' && ! $line->matches()->exists()
                ? $this->pairTransfer($line)
                : $this->matcher->run($line);
        }

        return $statement->refresh();
    }

    private function pairTransfer(BankLine $line): void
    {
        $line->update(['state' => 'open']);
        $this->matcher->run($line) || $line->refresh()->update(['state' => 'done', 'maybe' => null]);
    }
}
