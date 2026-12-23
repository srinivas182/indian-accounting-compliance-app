<?php

declare(strict_types=1);

namespace App\Support\Company;

use RuntimeException;

final class MissingCompany extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Company data was used without choosing a company first.');
    }
}
