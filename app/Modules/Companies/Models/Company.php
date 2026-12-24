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
 * @property string|null $mail_code
 */
final class Company extends Model
{
    use HasUuids;

    protected $fillable = ['name', 'gstin', 'pan', 'state_code', 'address', 'gst_kind', 'sells', 'setup_step', 'mail_code'];

    /** Where bills can be forwarded. Null until the server has a mail domain. */
    public function billAddress(): ?string
    {
        $domain = config('services.brevo.bills_domain');

        return filled($domain) && $this->mail_code !== null ? "bills-{$this->mail_code}@{$domain}" : null;
    }

    protected $attributes = ['gst_kind' => 'none', 'sells' => 'services'];
}
