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
 * @property string|null $gstin
 * @property string|null $pan
 * @property string|null $state_code
 * @property string|null $address
 * @property string $gst_kind
 * @property string $sells
 * @property int|null $setup_step
 */
final class Company extends Model
{
    use HasUuids;

    protected $fillable = ['name', 'gstin', 'pan', 'state_code', 'address', 'gst_kind', 'sells', 'setup_step'];

    protected $attributes = ['gst_kind' => 'none', 'sells' => 'services'];
}
