<?php

declare(strict_types=1);

namespace App\Modules\Salaries\Models;

use App\Support\Company\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $document_id
 * @property Carbon $month
 * @property int $people
 * @property int $total_paise
 * @property list<array{name: string, paise: int}> $rows
 * @property Carbon|null $removed_at
 */
final class SalarySheet extends Model
{
    use BelongsToCompany, HasUuids;

    protected $fillable = ['document_id', 'added_by', 'month', 'people', 'total_paise', 'rows', 'removed_at'];

    protected function casts(): array
    {
        return ['month' => 'date', 'people' => 'integer', 'total_paise' => 'integer', 'rows' => 'array', 'removed_at' => 'datetime'];
    }
}
