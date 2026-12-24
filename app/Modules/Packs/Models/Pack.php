<?php

declare(strict_types=1);

namespace App\Modules\Packs\Models;

use App\Modules\Identity\Models\User;
use App\Support\Company\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $company_id
 * @property string $made_by
 * @property Carbon $from_day
 * @property Carbon $to_day
 * @property bool $is_everything
 * @property bool $has_salaries
 * @property bool $is_complete
 * @property string $state
 * @property string|null $path
 * @property int|null $bytes
 * @property int|null $files
 * @property Carbon $created_at
 * @property-read User $maker
 */
final class Pack extends Model
{
    use BelongsToCompany, HasUuids;

    public const KEEP_DAYS = 30;

    protected $guarded = ['id', 'company_id'];

    protected $attributes = ['is_everything' => false, 'has_salaries' => false, 'is_complete' => false, 'state' => 'waiting', 'path' => null, 'bytes' => null, 'files' => null];

    protected function casts(): array
    {
        return ['from_day' => 'date', 'to_day' => 'date', 'is_everything' => 'boolean', 'has_salaries' => 'boolean', 'is_complete' => 'boolean', 'bytes' => 'integer', 'files' => 'integer'];
    }

    /** @return BelongsTo<User, $this> */
    public function maker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'made_by');
    }

    public function title(): string
    {
        return $this->is_everything ? 'All data' : $this->from_day->format('F Y');
    }

    public function fileName(): string
    {
        return ($this->is_everything ? 'All-data-'.$this->created_at->format('Y-m-d') : $this->from_day->format('Y-m').'-pack'.($this->is_complete ? '' : '-INCOMPLETE')).'.zip';
    }
}
