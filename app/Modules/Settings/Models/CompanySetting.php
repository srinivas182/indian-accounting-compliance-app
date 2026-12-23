<?php

declare(strict_types=1);

namespace App\Modules\Settings\Models;

use App\Support\Company\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $key
 * @property mixed $value
 */
final class CompanySetting extends Model
{
    use BelongsToCompany, HasUuids;

    protected $fillable = ['key', 'value', 'starts_at'];

    protected $dateFormat = 'Y-m-d H:i:s.uP';

    protected function casts(): array
    {
        return ['value' => 'json', 'starts_at' => 'datetime'];
    }
}
