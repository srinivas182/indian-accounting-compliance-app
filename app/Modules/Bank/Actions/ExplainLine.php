<?php

declare(strict_types=1);

namespace App\Modules\Bank\Actions;

use App\Modules\Bank\Enums\Means;
use App\Modules\Bank\Matching\LineSorter;
use App\Modules\Bank\Models\BankLine;
use App\Modules\Bank\Models\PartyMemory;
use App\Modules\History\History;
use DomainException;
use Illuminate\Support\Facades\DB;

/** A person says what a line is. The app remembers it and uses it for the same party from now on. */
final readonly class ExplainLine
{
    public function __construct(private LineSorter $sorter, private History $history) {}

    /** @return int how many other open lines got the same answer */
    public function handle(BankLine $line, Means $means, ?string $categoryId, string $by, bool $noBill = false): int
    {
        return DB::transaction(function () use ($line, $means, $categoryId, $by, $noBill): int {
            $line = BankLine::query()->lockForUpdate()->findOrFail($line->id);

            if ($line->matches()->exists()) {
                throw new DomainException('This line is matched. Undo the match first.');
            }

            $this->apply($line, $means, $categoryId);
            $noBill ? $line->update(['state' => 'done']) : null; // The person says that this one needs no bill.
            $this->history->record('bank.explained', $line, after: ['name' => $line->party ?? mb_substr($line->words, 0, 60), 'amount_paise' => $line->size(), 'means' => $means->label()], byUserId: $by);

            // A sale or a refund from someone does not mean that the next one is the same.
            if ($line->party === null || in_array($means, [Means::Sale, Means::Refund], true)) {
                return 0;
            }

            PartyMemory::query()->updateOrCreate(['party' => $line->party, 'money_in' => $line->isIn()], ['means' => $means, 'category_id' => $categoryId]);
            $others = BankLine::query()->open()->whereKeyNot($line->id)->where('party', $line->party)->where('amount_paise', $line->isIn() ? '>' : '<', 0)
                ->where(fn ($q) => $q->whereNull('sorted_by')->orWhere('sorted_by', '!=', 'person'))->whereNull('maybe')->get();
            $others->each(fn (BankLine $other) => $this->apply($other, $means, $categoryId, 'memory'));

            return $others->count();
        });
    }

    private function apply(BankLine $line, Means $means, ?string $categoryId, string $how = 'person'): void
    {
        $line->fill(['means' => $means, 'category_id' => $categoryId, 'sorted_by' => $how, 'maybe' => null]);
        $line->state = $this->sorter->needsNothing($line) ? 'done' : 'open';
        $line->save();
    }
}
