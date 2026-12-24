<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Actions;

use App\Modules\Documents\Jobs\ReadBill;
use App\Modules\Documents\Models\Document;
use App\Modules\Expenses\Models\Expense;
use App\Support\Company\CompanyContext;

/** Makes a draft for a new file and starts reading it. */
final readonly class AddBill
{
    public function __construct(private CompanyContext $context) {}

    public function handle(Document $document, string $personId, string $cameFrom = 'website'): Expense
    {
        $draft = Expense::create(['added_by' => $personId, 'bill_id' => $document->id, 'came_from' => $cameFrom]);
        ReadBill::dispatch($this->context->requireCompanyId(), $document->id)->afterCommit();

        return $draft;
    }
}
