<?php

declare(strict_types=1);

namespace App\Support\India;

final readonly class GstCompany
{
    public function __construct(public string $name, public string $address, public bool $composition = false) {}
}
