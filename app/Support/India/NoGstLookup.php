<?php

declare(strict_types=1);

namespace App\Support\India;

/** Used until a GST data provider is chosen. The owner types the name and address. */
final class NoGstLookup implements GstLookup
{
    public function find(Gstin $gstin): ?GstCompany
    {
        return null;
    }
}
