<?php

declare(strict_types=1);

namespace App\Modules\Bank\Models;

use App\Modules\Documents\Models\Document;
use App\Support\Company\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One file from the bank.
 *
 * @property string $id
 * @property string $account_id
 * @property string $document_id
 * @property string $status
 * @property Carbon|null $from_day
 * @property Carbon|null $to_day
 * @property int|null $opening_paise
 * @property int|null $closing_paise
 * @property bool|null $balances
 * @property int $new_lines
 * @property-read MoneyAccount $account
 * @property-read Document $document
 */
final class Statement extends Model
{
    use BelongsToCompany, HasUuids;

    protected $guarded = ['id', 'company_id'];

    protected $attributes = ['status' => 'checking', 'from_day' => null, 'to_day' => null, 'opening_paise' => null, 'closing_paise' => null, 'balances' => null, 'new_lines' => 0];

    protected function casts(): array
    {
        return ['from_day' => 'date', 'to_day' => 'date', 'opening_paise' => 'integer', 'closing_paise' => 'integer', 'balances' => 'boolean', 'new_lines' => 'integer'];
    }

    /** @return BelongsTo<MoneyAccount, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(MoneyAccount::class);
    }

    /** @return BelongsTo<Document, $this> */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }
}
