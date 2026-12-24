<?php

declare(strict_types=1);

namespace App\Modules\Invoices\Models;

use App\Support\Company\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $name
 * @property string|null $email
 * @property string|null $mobile
 * @property string|null $gstin
 * @property string $country
 * @property string|null $state_code
 * @property string|null $address
 * @property bool $is_sez
 * @property string $currency
 */
final class Customer extends Model
{
    use BelongsToCompany, HasUuids;

    protected $fillable = ['name', 'email', 'mobile', 'gstin', 'country', 'state_code', 'address', 'is_sez', 'currency'];

    protected $attributes = ['email' => null, 'mobile' => null, 'gstin' => null, 'country' => 'IN', 'state_code' => null, 'address' => null, 'is_sez' => false, 'currency' => 'INR'];

    protected function casts(): array
    {
        return ['is_sez' => 'boolean'];
    }
}
