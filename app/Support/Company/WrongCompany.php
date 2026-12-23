<?php

declare(strict_types=1);

namespace App\Support\Company;

use RuntimeException;

final class WrongCompany extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('A record cannot be saved in, or moved to, another company.');
    }
}
