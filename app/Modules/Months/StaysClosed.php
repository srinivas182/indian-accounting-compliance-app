<?php

declare(strict_types=1);

namespace App\Modules\Months;

use App\Modules\Months\Models\ClosedMonth;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * Stops changes to an entry of a closed month, wherever they come from: a page, the bot, or a job.
 * Things that do not change the books, such as "paid later" or a reminder, still work.
 *
 * @phpstan-require-extends Model
 */
trait StaysClosed
{
    /** The column with the date of the entry. */
    abstract protected static function dayColumn(): string;

    /** @return list<string> a change in one of these changes the books */
    abstract protected static function bookColumns(): array;

    /** A draft is not in the books yet. */
    protected function isInBooks(): bool
    {
        return true;
    }

    protected static function bootStaysClosed(): void
    {
        static::saving(function (self $entry): void {
            if (! $entry->isInBooks() || ($entry->exists && ! $entry->isDirty([static::dayColumn(), ...static::bookColumns()]))) {
                return;
            }

            // The day it had, and the day it gets: both months must be open.
            foreach (array_unique(array_filter([self::monthOf($entry->getAttribute(static::dayColumn())), $entry->exists ? self::monthOf($entry->getOriginal(static::dayColumn())) : null])) as $month) {
                if (ClosedMonth::query()->whereNull('opened_at')->whereDate('month', $month)->exists()) {
                    throw MonthIsClosed::on(CarbonImmutable::parse($month));
                }
            }
        });
    }

    private static function monthOf(mixed $day): ?string
    {
        return $day instanceof DateTimeInterface || (is_string($day) && $day !== '') ? CarbonImmutable::parse($day)->format('Y-m-01') : null;
    }
}
