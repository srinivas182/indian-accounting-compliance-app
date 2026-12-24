<?php

declare(strict_types=1);

namespace App\Modules\Bank\Reading;

use App\Modules\Bank\Models\Statement;
use App\Modules\Documents\Models\Document;
use Illuminate\Support\Facades\Storage;

/** Reads the stored file of a statement, with the columns this account uses. */
final readonly class StatementFile
{
    public function __construct(private StatementReader $reader) {}

    public function read(Statement $statement): ReadStatement
    {
        $file = tempnam(sys_get_temp_dir(), 'bank').'.'.pathinfo($statement->document->path, PATHINFO_EXTENSION);
        file_put_contents($file, Storage::disk(Document::disk())->get($statement->document->path));

        try {
            return $this->reader->read($file, $statement->account->isCard(), $statement->account->columns);
        } finally {
            @unlink($file);
        }
    }
}
