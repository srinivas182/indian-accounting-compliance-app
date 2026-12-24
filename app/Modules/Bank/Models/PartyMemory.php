<?php

declare(strict_types=1);

namespace App\Modules\Bank\Models;

use App\Modules\Bank\Enums\Means;
use App\Support\Company\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $party
 * @property bool $money_in
 * @property Means $means
 * @property string|null $category_id
 */
final class PartyMemory extends Model
{
    use BelongsToCompany, HasUuids;

    protected $table = 'party_memory';

    protected $fillable = ['party', 'money_in', 'means', 'category_id'];

    protected function casts(): array
    {
        return ['money_in' => 'boolean', 'means' => Means::class];
    }
}
