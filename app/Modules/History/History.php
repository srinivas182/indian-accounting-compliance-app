<?php

declare(strict_types=1);

namespace App\Modules\History;

use App\Modules\History\Models\HistoryEntry;
use App\Support\Company\CompanyContext;
use Illuminate\Database\Eloquent\Model;

/** Writes who changed what. Never pass codes, passwords or full account numbers. */
final readonly class History
{
    public function __construct(private CompanyContext $context) {}

    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    public function record(string $action, Model $subject, ?array $before = null, ?array $after = null, ?string $byUserId = null): HistoryEntry
    {
        return HistoryEntry::create([
            'user_id' => $byUserId ?? $this->context->userId(),
            'action' => $action,
            'subject_type' => class_basename($subject),
            'subject_id' => $subject->getKey(),
            'before' => $before,
            'after' => $after,
        ]);
    }
}
