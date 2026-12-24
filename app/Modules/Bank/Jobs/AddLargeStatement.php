<?php

declare(strict_types=1);

namespace App\Modules\Bank\Jobs;

use App\Modules\Bank\Actions\AddStatement;
use App\Modules\Bank\Models\Statement;
use App\Modules\Bank\Reading\StatementFile;
use App\Support\Company\CompanyContext;
use DomainException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Sorts a long statement in the background, so nobody waits at a blank page. */
final class AddLargeStatement implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 840;

    public function __construct(public readonly string $companyId, public readonly string $statementId, public readonly string $userId, public readonly ?int $closingPaise) {}

    public function handle(CompanyContext $context, AddStatement $add, StatementFile $file): void
    {
        $before = $context->userId();
        $context->actAs($this->userId);

        try {
            $context->run($this->companyId, function () use ($add, $file): void {
                $statement = Statement::query()->with('account', 'document')->findOrFail($this->statementId);

                try {
                    $add->handle($statement, $file->read($statement), $this->closingPaise);
                } catch (DomainException) {
                    // A closed month, for example. The person checks the file again and sees why.
                    Statement::query()->whereKey($statement->id)->where('status', 'adding')->update(['status' => 'checking']);
                }
            });
        } finally {
            $context->actAs($before);
        }
    }

    public function failed(?Throwable $e): void
    {
        app(CompanyContext::class)->run($this->companyId, fn () => Statement::query()->whereKey($this->statementId)->where('status', 'adding')->update(['status' => 'checking']));
    }
}
