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

    /** Must run inside a transaction: if the work fails, the number is free again. */
    public static function next(string $kind, FiscalYear $year): int
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Take a number only inside a transaction.');
        }

        $series = self::query()->firstOrCreate(['kind' => $kind, 'year' => $year->name()]);
        $series = self::query()->lockForUpdate()->findOrFail($series->id);
        $series->increment('last');

        return $series->last;
    }
}
