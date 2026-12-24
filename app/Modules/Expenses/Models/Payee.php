<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Models;

use App\Support\Company\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * A shop, provider or person the company pays. It remembers its usual category.
 *
 * @property string $id
 * @property string $name
 * @property string $match_name
 * @property string|null $gstin
 * @property string|null $category_id
 * @property string|null $pay_to_hash
 * @property string|null $pay_to_last4
 */
final class Payee extends Model
{
    use BelongsToCompany, HasUuids;

    protected $fillable = ['name', 'match_name', 'gstin', 'category_id', 'pay_to_hash', 'pay_to_last4'];

    protected $attributes = ['gstin' => null, 'category_id' => null, 'pay_to_hash' => null, 'pay_to_last4' => null];

    /** "M/s. Lakshmi  Pantry" and "lakshmi pantry" are the same shop. */
    public static function matchName(string $name): string
    {
        $plain = Str::lower(Str::ascii($name));
        $plain = (string) preg_replace('/^(m\/s\.?|mr\.?|mrs\.?|ms\.?)\s+/', '', trim($plain));
        $plain = (string) preg_replace('/\b(private|pvt|limited|ltd|llp|india|inc)\b\.?/', '', $plain);
        $plain = trim((string) preg_replace('/[^a-z0-9]+/', ' ', $plain));

        return $plain === '' ? Str::lower(trim($name)) : $plain;
    }

    public static function named(string $name): self
    {
        $name = trim((string) preg_replace('/\s+/', ' ', $name));

        return self::query()->firstOrCreate(['match_name' => self::matchName($name)], ['name' => $name]);
    }
}
