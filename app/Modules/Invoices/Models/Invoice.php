<?php

declare(strict_types=1);

namespace App\Modules\Invoices\Models;

use App\Modules\Invoices\Enums\Supply;
use App\Modules\Months\StaysClosed;
use App\Support\Company\BelongsToCompany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * An invoice, or a credit or debit note against one. Once final, PostgreSQL refuses to change it.
 *
 * @property string $id
 * @property string $company_id
 * @property string $kind
 * @property string $status
 * @property string|null $number
 * @property string $customer_id
 * @property string|null $against_id
 * @property Carbon $dated
 * @property Carbon|null $due_on
 * @property Supply|null $supply
 * @property string $currency
 * @property int $inr_rate_micros
 * @property int $net
 * @property int $cgst
 * @property int $sgst
 * @property int $igst
 * @property int $total
 * @property int $total_inr_paise
 * @property string|null $reason
 * @property string|null $notes
 * @property string|null $po_number
 * @property array<string, mixed>|null $shows
 * @property string|null $public_token
 * @property Carbon|null $final_at
 * @property Carbon|null $sent_at
 * @property Carbon|null $last_reminded_at
 * @property int $reminders
 * @property-read Customer $customer
 * @property-read Invoice|null $against
 */
final class Invoice extends Model
{
    use BelongsToCompany, HasUuids, StaysClosed;

    protected $guarded = ['id', 'company_id'];

    protected $hidden = ['public_token'];

    protected $attributes = [
        'kind' => 'invoice', 'status' => 'draft', 'number' => null, 'against_id' => null, 'due_on' => null, 'supply' => null, 'currency' => 'INR', 'inr_rate_micros' => 1_000_000,
        'net' => 0, 'cgst' => 0, 'sgst' => 0, 'igst' => 0, 'total' => 0, 'total_inr_paise' => 0, 'reason' => null, 'notes' => null, 'po_number' => null, 'shows' => null,
        'public_token' => null, 'final_at' => null, 'sent_at' => null, 'last_reminded_at' => null, 'reminders' => 0,
    ];

    protected function casts(): array
    {
        return [
            'dated' => 'date', 'due_on' => 'date', 'supply' => Supply::class, 'shows' => 'array', 'final_at' => 'datetime', 'sent_at' => 'datetime', 'last_reminded_at' => 'datetime',
            ...array_fill_keys(['inr_rate_micros', 'net', 'cgst', 'sgst', 'igst', 'total', 'total_inr_paise', 'reminders'], 'integer'),
        ];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<Invoice, $this> */
    public function against(): BelongsTo
    {
        return $this->belongsTo(self::class, 'against_id');
    }

    /** @return HasMany<InvoiceLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(InvoiceLine::class)->orderBy('position');
    }

    /** @param Builder<Invoice> $query */
    public function scopeFinal(Builder $query): void
    {
        $query->where('status', 'final');
    }

    public function isFinal(): bool
    {
        return $this->status === 'final';
    }

    /** What the customer still has to pay, in the invoice currency: total, less credit notes, plus debit notes, less money that came. */
    public function leftToPay(): int
    {
        $notes = self::query()->final()->where('against_id', $this->id)->selectRaw("coalesce(sum(case kind when 'credit_note' then -total else total end), 0) as sum")->toBase()->value('sum');
        $came = Receipt::query()->where('invoice_id', $this->id)->whereNull('cancelled_at')->sum('settles');

        return $this->total + (int) $notes - (int) $came;
    }

    protected static function dayColumn(): string
    {
        return 'dated';
    }

    /** @return list<string> */
    protected static function bookColumns(): array
    {
        return ['status'];
    }

    protected function isInBooks(): bool
    {
        return $this->isFinal();
    }
}
