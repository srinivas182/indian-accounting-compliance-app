<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Models;

use App\Modules\Companies\Enums\Ability;
use App\Modules\Companies\Support\CurrentMember;
use App\Modules\Documents\Models\Document;
use App\Modules\Expenses\Enums\ExpenseStatus;
use App\Modules\Expenses\Enums\PaidFrom;
use App\Modules\Identity\Models\User;
use App\Modules\Months\StaysClosed;
use App\Modules\Vouchers\Models\Voucher;
use App\Support\Company\BelongsToCompany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * Money spent for the company. The amount includes GST.
 *
 * @property string $id
 * @property string $company_id
 * @property string $added_by
 * @property ExpenseStatus $status
 * @property string|null $payee_id
 * @property string|null $category_id
 * @property Carbon|null $spent_on
 * @property int|null $amount_paise
 * @property int|null $gst_paise
 * @property string|null $purpose
 * @property PaidFrom|null $paid_from
 * @property string|null $paid_how
 * @property string|null $reference
 * @property string|null $bill_number
 * @property string|null $no_bill_reason
 * @property string|null $split_from
 * @property string|null $bill_id
 * @property string $came_from
 * @property Carbon|null $cancelled_at
 * @property Carbon|null $asked_at
 * @property Carbon|null $due_on
 * @property Carbon|null $reminded_at
 * @property string|null $decided_by
 * @property Carbon|null $decided_at
 * @property string|null $decision_note
 * @property Carbon $created_at
 * @property-read Payee|null $payee
 * @property-read Category|null $category
 * @property-read User $adder
 * @property-read Document|null $bill
 * @property-read Voucher|null $voucher
 */
final class Expense extends Model
{
    use BelongsToCompany, HasUuids, StaysClosed;

    protected $guarded = ['id', 'company_id'];

    protected $attributes = [
        'status' => 'draft', 'payee_id' => null, 'category_id' => null, 'spent_on' => null, 'amount_paise' => null, 'gst_paise' => null, 'purpose' => null,
        'paid_from' => null, 'paid_how' => null, 'reference' => null, 'bill_number' => null, 'no_bill_reason' => null, 'split_from' => null, 'bill_id' => null, 'came_from' => 'website', 'cancelled_at' => null,
        'due_on' => null, 'asked_at' => null, 'reminded_at' => null, 'decided_by' => null, 'decided_at' => null, 'decision_note' => null,
    ];

    protected function casts(): array
    {
        return ['status' => ExpenseStatus::class, 'paid_from' => PaidFrom::class, 'spent_on' => 'date', 'due_on' => 'date', 'amount_paise' => 'integer', 'gst_paise' => 'integer', 'cancelled_at' => 'datetime', 'asked_at' => 'datetime', 'reminded_at' => 'datetime', 'decided_at' => 'datetime'];
    }

    /** @return BelongsTo<Payee, $this> */
    public function payee(): BelongsTo
    {
        return $this->belongsTo(Payee::class);
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** @return BelongsTo<Document, $this> */
    public function bill(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    /** @return BelongsTo<User, $this> */
    public function adder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'added_by');
    }

    /** @return HasOne<Voucher, $this> the voucher that counts now */
    public function voucher(): HasOne
    {
        return $this->hasOne(Voucher::class)->whereNull('ended_at');
    }

    /**
     * What this person may see: staff only their own, salaries only with permission.
     *
     * @param  Builder<Expense>  $query
     */
    public function scopeVisible(Builder $query): void
    {
        $member = app(CurrentMember::class);

        if (! $member->may(Ability::SeeAllExpenses)) {
            $query->where('added_by', $member->userId());
        }

        if (! $member->may(Ability::SeeSalaries)) {
            $query->whereDoesntHave('category', fn (Builder $category) => $category->where('is_private', true));
        }
    }

    /**
     * Real spending: approved, not cancelled.
     *
     * @param  Builder<Expense>  $query
     */
    public function scopeCounted(Builder $query): void
    {
        $query->where('status', ExpenseStatus::Approved)->whereNull('cancelled_at');
    }

    protected static function dayColumn(): string
    {
        return 'spent_on';
    }

    /** @return list<string> */
    protected static function bookColumns(): array
    {
        return ['status', 'amount_paise', 'gst_paise', 'payee_id', 'category_id', 'cancelled_at', 'bill_id', 'bill_number', 'no_bill_reason'];
    }

    protected function isInBooks(): bool
    {
        return $this->status === ExpenseStatus::Approved;
    }
}
