<?php

declare(strict_types=1);

namespace App\Modules\StaffMoney\Models;

use App\Modules\Identity\Models\User;
use App\Support\Company\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Money the company paid back to a person. It is never an expense: the expenses were counted already.
 *
 * @property string $id
 * @property string $user_id
 * @property string $number
 * @property Carbon $dated
 * @property int $total_paise
 * @property int $from_advance_paise
 * @property int $paid_paise
 * @property string|null $paid_how
 * @property string|null $reference
 * @property Carbon|null $cancelled_at
 * @property-read User $user
 */
final class Payback extends Model
{
    use BelongsToCompany, HasUuids;

    protected $fillable = ['user_id', 'number', 'dated', 'total_paise', 'from_advance_paise', 'paid_paise', 'paid_how', 'reference', 'recorded_by', 'cancelled_at'];

    protected function casts(): array
    {
        return ['dated' => 'date', 'total_paise' => 'integer', 'from_advance_paise' => 'integer', 'paid_paise' => 'integer', 'cancelled_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<PaybackItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(PaybackItem::class);
    }
}
