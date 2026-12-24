<?php

declare(strict_types=1);

namespace App\Modules\Plans\Models;

use App\Support\Company\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $plan_code
 * @property bool $is_trial
 * @property Carbon|null $until
 * @property-read Plan $plan
 */
final class Subscription extends Model
{
    use BelongsToCompany, HasUuids;

    protected $guarded = ['id', 'company_id'];

    protected $attributes = ['is_trial' => false, 'until' => null];

    protected function casts(): array
    {
        return ['is_trial' => 'boolean', 'until' => 'date'];
    }

    /** @return BelongsTo<Plan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'plan_code', 'code');
    }
}
