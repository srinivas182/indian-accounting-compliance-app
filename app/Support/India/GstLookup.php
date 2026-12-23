<?php

declare(strict_types=1);

namespace App\Support\India;

/** Finds a company by its GST number, through a paid data provider. */
interface GstLookup
{
    /** Null when it cannot be found or the provider does not answer. It never throws. */
    public function find(Gstin $gstin): ?GstCompany;
}
