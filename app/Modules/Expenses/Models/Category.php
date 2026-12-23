<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Models;

use App\Support\Company\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string|null $code
 * @property string $group
 * @property string $name
 * @property string $kind
 * @property bool $is_private
 * @property int $position
 * @property Carbon|null $hidden_at
 */
final class Category extends Model
{
    use BelongsToCompany, HasUuids;

    protected $fillable = ['code', 'group', 'name', 'kind', 'is_private', 'position', 'hidden_at'];

    protected function casts(): array
    {
        return ['is_private' => 'boolean', 'hidden_at' => 'datetime'];
    }
}
