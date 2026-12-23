<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Actions;

use App\Modules\Expenses\Models\Category;
use App\Modules\Expenses\Support\StartingCategories;
use App\Support\Company\CompanyContext;
use Illuminate\Support\Str;

final readonly class AddStartingCategories
{
    public function __construct(private CompanyContext $context) {}

    public function handle(): void
    {
        $rows = [];
        $now = now();

        foreach (StartingCategories::ALL as $group => $categories) {
            foreach ($categories as $code => $category) {
                $rows[] = [
                    'id' => (string) Str::uuid7(),
                    'company_id' => $this->context->requireCompanyId(),
                    'code' => $code,
                    'group' => $group,
                    'name' => $category[0],
                    'kind' => $category[2] ?? 'expense',
                    'is_private' => in_array($code, StartingCategories::PRIVATE, true),
                    'position' => count($rows),
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        Category::query()->insert($rows);
    }
}
