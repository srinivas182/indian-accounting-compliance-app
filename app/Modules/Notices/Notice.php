<?php

declare(strict_types=1);

namespace App\Modules\Notices;

use App\Support\Company\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One thing a person is told inside the app.
 *
 * @property string $id
 * @property string $user_id
 * @property string $title
 * @property list<string> $lines
 * @property list<array{id: string, title: string}> $choices
 * @property string|null $url
 * @property string|null $url_label
 * @property Carbon|null $hidden_at
 * @property Carbon $created_at
 */
final class Notice extends Model
{
    use BelongsToCompany, HasUuids;

    protected $guarded = ['id', 'company_id'];

    protected function casts(): array
    {
        return ['lines' => 'array', 'choices' => 'array', 'hidden_at' => 'datetime'];
    }
}
