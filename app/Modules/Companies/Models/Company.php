<?php

declare(strict_types=1);

namespace App\Modules\Companies\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * PostgreSQL shows a company only to its members, or while working inside it.
 *
 * @property string $id
 * @property string $name
 */
final class Company extends Model
{
    use HasUuids;

    protected $fillable = ['name'];
}
