<?php

declare(strict_types=1);

namespace App\Support\Numbers;

use App\Support\Company\BelongsToCompany;
use App\Support\India\FiscalYear;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Running numbers without gaps or repeats, starting again each April.
 *
 * @property int $last
 */
final class NumberSeries extends Model
{
    use BelongsToCompany, HasUuids;

    protected $fillable = ['kind', 'year', 'last'];

    protected $attributes = ['last' => 0];

    protected function casts(): array
    {
        return ['last' => 'integer'];
    }

    /** Must run inside a transaction: if the work fails, the number is free again. */
    public static function next(string $kind, FiscalYear $year, int $first = 1): int
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Take a number only inside a transaction.');
        }

        $series = self::query()->firstOrCreate(['kind' => $kind, 'year' => $year->name()]);
        $series = self::query()->lockForUpdate()->findOrFail($series->id);
        // A company that starts mid-year continues from its old numbers.
        $series->update(['last' => max($series->last + 1, $first)]);

        return $series->last;
    }
}
