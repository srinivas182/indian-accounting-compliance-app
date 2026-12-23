<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

use App\Modules\Expenses\Models\Category;
use App\Modules\Expenses\Models\Payee;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

/** Suggests a category from what the company did before, then from known words. A person can always change it. */
final class CategoryGuesser
{
    /** @var array<string, string>|null word => code */
    private static ?array $words = null;

    public function guess(string $text, ?Payee $payee = null): ?Category
    {
        if ($payee?->category_id !== null) {
            return Category::query()->find($payee->category_id);
        }

        $code = $this->code($text);

        return $code === null ? null : Category::query()->where('code', $code)->whereNull('hidden_at')->first();
    }

    /** Longer words win: "client lunch" is a customer meal, "lunch" is a staff meal. */
    public function code(string $text): ?string
    {
        $text = ' '.trim((string) preg_replace('/[^a-z0-9]+/', ' ', Str::lower($text))).' ';
        $best = null;
        $length = 0;

        foreach (self::words() as $word => $code) {
            if (strlen($word) > $length && str_contains($text, " {$word} ")) {
                [$best, $length] = [$code, strlen($word)];
            }
        }

        return $best;
    }

    /** @return array<string, string> */
    private static function words(): array
    {
        if (self::$words !== null) {
            return self::$words;
        }

        $words = [];

        foreach (StartingCategories::ALL as $categories) {
            foreach ($categories as $code => $category) {
                foreach (explode(' ', $category[1]) as $word) {
                    $words[str_replace('-', ' ', $word)] = $code;
                }
            }
        }

        return self::$words = $words;
    }

    /** @return Collection<int, Category> the ones a person can choose */
    public function choices(bool $withPrivate): Collection
    {
        return Category::query()->whereNull('hidden_at')->when(! $withPrivate, fn ($q) => $q->where('is_private', false))->orderBy('position')->get();
    }
}
