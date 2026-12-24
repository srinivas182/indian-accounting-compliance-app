<?php

declare(strict_types=1);

namespace App\Modules\Approvals\Models;

use App\Modules\Identity\Models\User;
use App\Support\Company\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * The link in an approval message. It works once, for one person and one amount, for three days.
 *
 * @property string $id
 * @property string $expense_id
 * @property string $user_id
 * @property int $amount_paise
 * @property Carbon $expires_at
 * @property Carbon|null $used_at
 * @property-read User $user
 */
final class ApprovalLink extends Model
{
    use BelongsToCompany, HasUuids;

    public const DAYS = 3;

    protected $fillable = ['expense_id', 'user_id', 'token_hash', 'amount_paise', 'expires_at', 'used_at'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'used_at' => 'datetime', 'amount_paise' => 'integer'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
