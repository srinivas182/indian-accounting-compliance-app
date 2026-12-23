<?php

declare(strict_types=1);

namespace App\Support\Company;

use Closure;
use Illuminate\Support\Facades\DB;
use PDO;
use PDOException;

/**
 * Knows which person and which company the current work belongs to.
 *
 * The same two values are given to PostgreSQL, where the row rules use them.
 * With no company set, both Laravel and PostgreSQL return nothing.
 */
final class CompanyContext
{
    private ?string $companyId = null;

    private ?string $userId = null;

    public function companyId(): ?string
    {
        return $this->companyId;
    }

    public function userId(): ?string
    {
        return $this->userId;
    }

    /** @throws MissingCompany */
    public function requireCompanyId(): string
    {
        return $this->companyId ?? throw new MissingCompany;
    }

    public function actAs(?string $userId): void
    {
        $this->userId = $userId;
        $this->sync();
    }

    public function enter(string $companyId): void
    {
        $this->companyId = $companyId;
        $this->sync();
    }

    /** Must run after every request and job, because connections are reused. */
    public function clear(): void
    {
        $this->companyId = null;
        $this->userId = null;
        $this->sync();
    }

    /**
     * Run work for one company, then go back to the company that was set before.
     *
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    public function run(string $companyId, Closure $work): mixed
    {
        $before = $this->companyId;
        $this->enter($companyId);

        try {
            return $work();
        } finally {
            $this->companyId = $before;
            $this->sync();
        }
    }

    /** Give the values to one open database connection. */
    public function applyTo(PDO $pdo): void
    {
        $pdo->prepare("select set_config('app.company_id', ?, false), set_config('app.user_id', ?, false)")
            ->execute([$this->companyId ?? '', $this->userId ?? '']);
    }

    private function sync(): void
    {
        $connection = DB::connection();
        $pdo = $connection->getRawPdo();

        // Not open yet: the connector gives it the values when it opens.
        if (! $pdo instanceof PDO) {
            return;
        }

        // After a failed statement PostgreSQL refuses everything until rollback.
        // Dropping the connection is the safe choice: a new one gets the right values.
        try {
            $this->applyTo($pdo);
        } catch (PDOException $e) {
            if ($connection->transactionLevel() === 0) {
                throw $e;
            }

            $connection->disconnect();
        }
    }
}
