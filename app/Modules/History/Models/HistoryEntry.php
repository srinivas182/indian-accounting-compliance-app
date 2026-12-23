<?php

declare(strict_types=1);

namespace App\Modules\History\Models;

use App\Support\Company\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One line of history. PostgreSQL refuses to change or delete it.
 *
 * @property string $id
 * @property string $company_id
 * @property string|null $user_id
 * @property string $action
 * @property array<string, mixed>|null $before
 * @property array<string, mixed>|null $after
 * @property Carbon $created_at
 */
final class HistoryEntry extends Model
{
    use BelongsToCompany, HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'history';

    protected $fillable = ['user_id', 'action', 'subject_type', 'subject_id', 'before', 'after'];

    protected function casts(): array
    {
        return ['before' => 'array', 'after' => 'array'];
    }
}
