<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Actions;

use App\Modules\Documents\Jobs\ReadBill;
use App\Modules\Documents\Models\Document;
use App\Modules\Expenses\Models\Expense;
use App\Support\Company\CompanyContext;
use Throwable;

/** Makes a draft for a new file and reads it, later in the queue or right now. */
final readonly class AddBill
{
    public function __construct(private CompanyContext $context) {}

    public function handle(Document $document, string $personId, string $cameFrom = 'website', bool $now = false): Expense
    {
        $draft = Expense::create(['added_by' => $personId, 'bill_id' => $document->id, 'came_from' => $cameFrom]);

        if (! $now) {
            ReadBill::dispatch($this->context->requireCompanyId(), $document->id)->afterCommit();

            return $draft;
        }

        // In a chat the answer needs what the bill says. When reading fails, the person types it.
        try {
            ReadBill::dispatchSync($this->context->requireCompanyId(), $document->id);
        } catch (Throwable $e) {
            report($e);
            $document->update(['reading' => 'failed']);
        }

        return $draft;
    }
}
