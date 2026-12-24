<?php

declare(strict_types=1);

namespace App\Modules\Plans\Models;

use App\Support\Company\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What a company paid us, or wants to pay.
 *
 * @property string $id
 * @property string $company_id
 * @property string $plan_code
 * @property int $months
 * @property int $amount_paise
 * @property string $state
 * @property string|null $link_id
 * @property string|null $link_url
 * @property string|null $reference
 * @property Carbon|null $paid_at
 */
final class PlanPayment extends Model
{
    use BelongsToCompany, HasUuids;

    protected $guarded = ['id', 'company_id'];

    protected $attributes = ['state' => 'waiting', 'link_id' => null, 'link_url' => null, 'reference' => null, 'recorded_by' => null, 'paid_at' => null];

    protected function casts(): array
    {
        return ['months' => 'integer', 'amount_paise' => 'integer', 'paid_at' => 'datetime'];
    }
}
