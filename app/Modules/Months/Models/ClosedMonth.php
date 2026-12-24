<?php

declare(strict_types=1);

namespace App\Modules\Months\Models;

use App\Modules\Identity\Models\User;
use App\Support\Company\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property Carbon $month
 * @property string|null $note
 * @property list<string> $missing
 * @property Carbon|null $opened_at
 * @property string|null $open_reason
 * @property Carbon $created_at
 * @property-read User $closer
 */
final class ClosedMonth extends Model
{
    use BelongsToCompany, HasUuids;

    protected $guarded = ['id', 'company_id'];

    protected $attributes = ['note' => null, 'opened_by' => null, 'opened_at' => null, 'open_reason' => null];

    protected function casts(): array
    {
        return ['month' => 'date', 'missing' => 'array', 'opened_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }
}
