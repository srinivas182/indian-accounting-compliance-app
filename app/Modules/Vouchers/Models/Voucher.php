<?php

declare(strict_types=1);

namespace App\Modules\Vouchers\Models;

use App\Support\Company\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Proof for a payment that has no bill. Its words are frozen when it is made.
 *
 * @property string $id
 * @property string $expense_id
 * @property string $number
 * @property Carbon $dated
 * @property Carbon $created_at
 * @property array<string, string|null> $shows
 * @property Carbon|null $ended_at
 * @property string|null $ended_why
 */
final class Voucher extends Model
{
    use BelongsToCompany, HasUuids;

    protected $fillable = ['expense_id', 'number', 'dated', 'shows', 'ended_at', 'ended_why'];

    protected $attributes = ['ended_at' => null, 'ended_why' => null];

    protected function casts(): array
    {
        return ['dated' => 'date', 'shows' => 'array', 'ended_at' => 'datetime'];
    }
}
