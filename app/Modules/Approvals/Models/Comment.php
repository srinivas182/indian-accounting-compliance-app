<?php

declare(strict_types=1);

namespace App\Modules\Approvals\Models;

use App\Modules\Identity\Models\User;
use App\Support\Company\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A question or answer that stays with the entry it is about.
 *
 * @property string $id
 * @property string $subject_type
 * @property string $subject_id
 * @property string $user_id
 * @property string $body
 * @property Carbon $created_at
 * @property-read User $user
 */
final class Comment extends Model
{
    use BelongsToCompany, HasUuids;

    protected $fillable = ['subject_type', 'subject_id', 'user_id', 'body'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return list<array{id: string, by: string, body: string, when: string}> */
    public static function about(Model $subject): array
    {
        return array_values(self::query()->with('user')->where('subject_type', class_basename($subject))->where('subject_id', $subject->getKey())->oldest()->get()
            ->map(fn (Comment $c): array => ['id' => $c->id, 'by' => $c->user->name, 'body' => $c->body, 'when' => $c->created_at->timezone('Asia/Kolkata')->format('j M, g:i a')])->all());
    }
}
