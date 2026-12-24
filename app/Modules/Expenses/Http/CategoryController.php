<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Http;

use App\Modules\Expenses\Models\Category;
use App\Modules\History\History;
use App\Support\Company\CompanyContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

final readonly class CategoryController
{
    public function __construct(private History $history, private CompanyContext $context) {}

    public function index(): Response
    {
        return Inertia::render('settings/categories', [
            'categories' => Category::query()->orderBy('position')->get()
                ->map(fn (Category $c): array => ['id' => $c->id, 'group' => $c->group, 'name' => $c->name, 'hidden' => $c->hidden_at !== null, 'kind' => $c->kind])->all(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => $this->nameRules(null),
            'group' => ['required', 'string', Rule::exists(Category::class, 'group')],
        ], $this->words());
        $like = Category::query()->where('group', $data['group'])->orderByDesc('position')->firstOrFail();
        $category = Category::create([...$data, 'kind' => $like->kind, 'position' => $like->position]);
        $this->history->record('category.added', $category, after: ['name' => $category->name]);

        return back()->with('done', "{$category->name} added.");
    }

    public function update(Request $request, string $company, string $id): RedirectResponse
    {
        $category = Category::query()->findOrFail($id);
        $data = $request->validate(['name' => $this->nameRules($id), 'hidden' => ['required', 'boolean']], $this->words());
        $before = ['name' => $category->name, 'hidden' => $category->hidden_at !== null];
        $category->update(['name' => $data['name'], 'hidden_at' => $data['hidden'] ? now() : null]);
        $this->history->record('category.changed', $category, $before, $data);

        return back()->with('done', $data['hidden'] ? "{$category->name} is hidden. Old entries keep it." : 'Saved.');
    }

    /** @return list<mixed> */
    private function nameRules(?string $ignore): array
    {
        return ['required', 'string', 'max:60', Rule::unique(Category::class, 'name')->where('company_id', $this->context->requireCompanyId())->ignore($ignore)];
    }

    /** @return array<string, string> */
    private function words(): array
    {
        return ['name.required' => 'Enter a name.', 'name.unique' => 'You already have a category with this name.'];
    }
}
