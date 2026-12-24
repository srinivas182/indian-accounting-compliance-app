<?php

declare(strict_types=1);

namespace App\Modules\Bank\Models;

use App\Support\Company\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A bank account or credit card of the company.
 *
 * @property string $id
 * @property string $kind
 * @property string $name
 * @property string|null $last4
 * @property array<string, int|null>|null $columns
 * @property Carbon|null $closed_at
 */
final class MoneyAccount extends Model
{
    use BelongsToCompany, HasUuids;

    protected $fillable = ['kind', 'name', 'last4', 'columns', 'closed_at'];

    protected $attributes = ['last4' => null, 'columns' => null, 'closed_at' => null];

    protected function casts(): array
    {
        return ['columns' => 'array', 'closed_at' => 'datetime'];
    }

    public function isCard(): bool
    {
        return $this->kind === 'card';
    }
}
