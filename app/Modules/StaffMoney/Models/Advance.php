<?php

declare(strict_types=1);

namespace App\Modules\StaffMoney\Models;

use App\Support\Company\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $user_id
 * @property int $amount_paise
 * @property Carbon $dated
 * @property string $paid_how
 * @property string|null $reference
 * @property Carbon|null $cancelled_at
 */
final class Advance extends Model
{
    use BelongsToCompany, HasUuids;

    protected $fillable = ['user_id', 'amount_paise', 'dated', 'paid_how', 'reference', 'recorded_by', 'cancelled_at'];

    protected function casts(): array
    {
        return ['amount_paise' => 'integer', 'dated' => 'date', 'cancelled_at' => 'datetime'];
    }
}
