<?php

declare(strict_types=1);

namespace App\Modules\Invoices\Models;

use App\Modules\Months\StaysClosed;
use App\Support\Company\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Money that came in for an invoice.
 *
 * @property string $id
 * @property string $invoice_id
 * @property Carbon $dated
 * @property int $settles
 * @property int $received_paise
 * @property int $tds_paise
 * @property int $charges_paise
 * @property int $exchange_paise
 * @property string|null $reference
 * @property Carbon|null $cancelled_at
 * @property string|null $fira_id
 * @property-read Invoice $invoice
 */
final class Receipt extends Model
{
    use BelongsToCompany, HasUuids, StaysClosed;

    protected $guarded = ['id', 'company_id'];

    protected $attributes = ['tds_paise' => 0, 'charges_paise' => 0, 'exchange_paise' => 0, 'reference' => null, 'cancelled_at' => null, 'fira_id' => null];

    protected function casts(): array
    {
        return ['dated' => 'date', 'cancelled_at' => 'datetime', ...array_fill_keys(['settles', 'received_paise', 'tds_paise', 'charges_paise', 'exchange_paise'], 'integer')];
    }

    /** @return BelongsTo<Invoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    protected static function dayColumn(): string
    {
        return 'dated';
    }

    /** @return list<string> */
    protected static function bookColumns(): array
    {
        return ['settles', 'received_paise', 'tds_paise', 'charges_paise', 'exchange_paise', 'cancelled_at'];
    }
}
