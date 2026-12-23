<?php

declare(strict_types=1);

namespace App\Support\Company;

use Illuminate\Database\Connectors\PostgresConnector;
use PDO;

/**
 * Gives every newly opened connection the current person and company.
 * This also covers a connection that dropped and was opened again.
 */
final class CompanyAwarePostgresConnector extends PostgresConnector
{
    /** @param array<string, mixed> $config */
    public function connect(array $config): PDO
    {
        $pdo = parent::connect($config);
        app(CompanyContext::class)->applyTo($pdo);

        return $pdo;
    }
}
