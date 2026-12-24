<?php

declare(strict_types=1);

namespace App\Modules\Questions\Models;

use App\Modules\Identity\Models\User;
use App\Support\Company\BelongsToCompany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $company_id
 * @property string|null $subject_type
 * @property string|null $subject_id
 * @property string $about
 * @property Carbon|null $month
 * @property string $body
 * @property string $asked_by
 * @property string $assigned_to
 * @property Carbon $due_on
 * @property string $state
 * @property Carbon|null $answered_at
 * @property Carbon|null $closed_at
 * @property Carbon $created_at
 * @property-read User $asker
 * @property-read User $assignee
 */
final class Question extends Model
{
    use BelongsToCompany, HasUuids;

    protected $guarded = ['id', 'company_id'];

    protected $attributes = ['subject_type' => null, 'subject_id' => null, 'month' => null, 'state' => 'open', 'answered_at' => null, 'closed_at' => null];

    protected function casts(): array
    {
        return ['month' => 'date', 'due_on' => 'date', 'answered_at' => 'datetime', 'closed_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function asker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'asked_by');
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /** @param Builder<Question> $query */
    public function scopeOpen(Builder $query): void
    {
        $query->where('state', '!=', 'closed');
    }

    /**
     * Waits for this person: to answer, or to look at the answer.
     *
     * @param  Builder<Question>  $query
     */
    public function scopeWaitingFor(Builder $query, string $userId): void
    {
        $query->where(fn (Builder $q) => $q->where(fn (Builder $q) => $q->where('state', 'open')->where('assigned_to', $userId))->orWhere(fn (Builder $q) => $q->where('state', 'answered')->where('asked_by', $userId)));
    }
}
