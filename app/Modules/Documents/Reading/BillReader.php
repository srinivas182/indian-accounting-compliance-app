<?php

declare(strict_types=1);

namespace App\Modules\Documents\Reading;

/** Reads a bill. It only suggests: a person always sees the values before they count. */
interface BillReader
{
    /** @param string $file A path on this machine */
    public function read(string $file, string $mime, ?string $ourGstin): BillFacts;
}
