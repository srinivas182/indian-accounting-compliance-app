<?php

declare(strict_types=1);

namespace App\Modules\Invoices\Models;

use App\Support\Company\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $description
 * @property string|null $sac
 * @property int $quantity_thousandths
 * @property string|null $unit
 * @property int $rate
 * @property int $gst_rate_hundredths
 * @property int $net
 * @property int $cgst
 * @property int $sgst
 * @property int $igst
 */
final class InvoiceLine extends Model
{
    use BelongsToCompany, HasUuids;

    protected $guarded = ['id', 'company_id'];

    protected function casts(): array
    {
        return array_fill_keys(['quantity_thousandths', 'rate', 'gst_rate_hundredths', 'net', 'cgst', 'sgst', 'igst'], 'integer');
    }
}
