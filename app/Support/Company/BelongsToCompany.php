<?php

declare(strict_types=1);

namespace App\Support\Company;

use App\Modules\Companies\Models\Company;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Use on every model that holds company data.
 *
 * @mixin Model
 */
trait BelongsToCompany
{
    protected static function bootBelongsToCompany(): void
    {
        static::addGlobalScope('company', function (Builder $query): void {
            $query->where(
                $query->getModel()->qualifyColumn('company_id'),
                app(CompanyContext::class)->requireCompanyId(),
            );
        });

        static::creating(function (Model $model): void {
            $model->getAttribute('company_id')
                ?? $model->setAttribute('company_id', app(CompanyContext::class)->requireCompanyId());
        });

        static::saving(function (Model $model): void {
            $current = app(CompanyContext::class)->requireCompanyId();
            $target = $model->getAttribute('company_id') ?? $current;

            if ($target !== $current) {
                throw new WrongCompany;
            }
        });
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
