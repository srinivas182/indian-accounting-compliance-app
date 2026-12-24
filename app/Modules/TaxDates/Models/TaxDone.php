<?php

declare(strict_types=1);

namespace App\Modules\TaxDates\Models;

use App\Support\Company\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $what
 * @property Carbon $created_at
 */
final class TaxDone extends Model
{
    use BelongsToCompany, HasUuids;

    protected $table = 'tax_done';

    protected $guarded = ['id', 'company_id'];
}
