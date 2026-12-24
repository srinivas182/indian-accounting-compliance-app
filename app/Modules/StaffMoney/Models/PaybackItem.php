<?php

declare(strict_types=1);

namespace App\Modules\StaffMoney\Models;

use App\Modules\Expenses\Models\Expense;
use App\Support\Company\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $expense_id
 * @property int $amount_paise
 * @property-read Expense $expense
 */
final class PaybackItem extends Model
{
    use BelongsToCompany, HasUuids;

    protected $fillable = ['payback_id', 'expense_id', 'amount_paise'];

    protected function casts(): array
    {
        return ['amount_paise' => 'integer'];
    }

    /** @return BelongsTo<Expense, $this> */
    public function expense(): BelongsTo
    {
        return $this->belongsTo(Expense::class);
    }

    public static function isPaidBack(string $expenseId): bool
    {
        return self::query()->where('expense_id', $expenseId)
            ->whereIn('payback_id', Payback::query()->select('id')->whereNull('cancelled_at'))->exists();
    }
}
