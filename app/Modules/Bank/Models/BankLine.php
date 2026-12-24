<?php

declare(strict_types=1);

namespace App\Modules\Bank\Models;

use App\Modules\Bank\Enums\Means;
use App\Modules\Expenses\Models\Category;
use App\Modules\Months\StaysClosed;
use App\Support\Company\BelongsToCompany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One line of a statement. The date, words and amount never change. What it means can.
 *
 * @property string $id
 * @property string $company_id
 * @property string $account_id
 * @property string $statement_id
 * @property Carbon $dated
 * @property int $position
 * @property string $words
 * @property string|null $reference
 * @property int $amount_paise
 * @property int|null $balance_paise
 * @property string|null $party
 * @property string $state
 * @property Means|null $means
 * @property string|null $category_id
 * @property string|null $sorted_by
 * @property array{type: string, id: string, why: string, tds_paise?: int}|null $maybe
 * @property list<string>|null $said_no
 * @property-read MoneyAccount $account
 * @property-read Category|null $category
 */
final class BankLine extends Model
{
    use BelongsToCompany, HasUuids, StaysClosed;

    protected $guarded = ['id', 'company_id'];

    protected $attributes = ['reference' => null, 'balance_paise' => null, 'party' => null, 'state' => 'open', 'means' => null, 'category_id' => null, 'sorted_by' => null, 'maybe' => null, 'said_no' => null];

    protected function casts(): array
    {
        return ['dated' => 'date', 'amount_paise' => 'integer', 'balance_paise' => 'integer', 'means' => Means::class, 'maybe' => 'array', 'said_no' => 'array'];
    }

    /** @return BelongsTo<MoneyAccount, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(MoneyAccount::class);
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** @return HasMany<BankMatch, $this> */
    public function matches(): HasMany
    {
        return $this->hasMany(BankMatch::class)->whereNull('ended_at');
    }

    /** @param Builder<BankLine> $query */
    public function scopeOpen(Builder $query): void
    {
        $query->where('state', 'open');
    }

    public function isIn(): bool
    {
        return $this->amount_paise > 0;
    }

    public function size(): int
    {
        return abs($this->amount_paise);
    }

    public function refused(string $subjectId): bool
    {
        return in_array($subjectId, $this->said_no ?? [], true);
    }

    protected static function dayColumn(): string
    {
        return 'dated';
    }

    /** @return list<string> */
    protected static function bookColumns(): array
    {
        return ['amount_paise', 'means', 'category_id', 'state'];
    }
}
