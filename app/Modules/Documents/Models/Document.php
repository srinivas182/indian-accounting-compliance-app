<?php

declare(strict_types=1);

namespace App\Modules\Documents\Models;

use App\Modules\Documents\Reading\BillFacts;
use App\Support\Company\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A file the company sent: a bill, a statement, a certificate. Files are private and never change.
 *
 * @property string $id
 * @property string|null $added_by
 * @property string $path
 * @property string|null $preview_path
 * @property string $name
 * @property string $mime
 * @property int $bytes
 * @property string $sha256
 * @property string|null $look
 * @property string $reading
 * @property array<string, mixed>|null $facts
 * @property Carbon $created_at
 */
final class Document extends Model
{
    use BelongsToCompany, HasUuids;

    protected $fillable = ['added_by', 'path', 'preview_path', 'name', 'mime', 'bytes', 'sha256', 'look', 'reading', 'facts'];

    protected $attributes = ['preview_path' => null, 'look' => null, 'reading' => 'waiting', 'facts' => null];

    protected function casts(): array
    {
        return ['facts' => 'array'];
    }

    public function billFacts(): BillFacts
    {
        return BillFacts::fromArray($this->facts ?? []);
    }

    public static function disk(): string
    {
        return (string) config('filesystems.documents');
    }
}
