<?php

declare(strict_types=1);

namespace App\Modules\Plans\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property string $code
 * @property string $name
 * @property string $for_whom
 * @property int|null $price_paise
 * @property int|null $entries
 * @property int $position
 */
final class Plan extends Model
{
    protected $primaryKey = 'code';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['name', 'for_whom', 'price_paise', 'entries'];

    protected function casts(): array
    {
        return ['price_paise' => 'integer', 'entries' => 'integer', 'position' => 'integer'];
    }
}
