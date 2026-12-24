<?php

declare(strict_types=1);

namespace App\Modules\Review\Models;

use App\Support\Company\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $what
 */
final class Dismissed extends Model
{
    use BelongsToCompany, HasUuids;

    protected $table = 'dismissed';

    protected $guarded = ['id', 'company_id'];
}
