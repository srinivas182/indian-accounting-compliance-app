<?php

declare(strict_types=1);

namespace App\Modules\Bank\Models;

use App\Support\Company\BelongsToCompany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Links a bank line to what it paid for. Undoing ends the link, it is never deleted.
 *
 * @property string $id
 * @property string $bank_line_id
 * @property string $subject_type
 * @property string $subject_id
 * @property int $amount_paise
 * @property string|null $made_by
 * @property string|null $was_paid_from
 */
final class BankMatch extends Model
{
    use BelongsToCompany, HasUuids;

    protected $fillable = ['bank_line_id', 'subject_type', 'subject_id', 'amount_paise', 'made_by', 'was_paid_from', 'ended_at'];

    protected function casts(): array
    {
        return ['amount_paise' => 'integer', 'ended_at' => 'datetime'];
    }

    /** @return Builder<BankMatch> */
    public static function live(string $type): Builder
    {
        return self::query()->where('subject_type', $type)->whereNull('ended_at');
    }
}
