<?php

declare(strict_types=1);

use App\Modules\Expenses\Models\Expense;
use Tests\Office;

beforeEach(function (): void {
    $this->office = new Office;
    $this->actingAs($this->office->owner);
    $this->split = fn (Expense $e, array $parts) => $this->post("{$this->office->url}/expenses/{$e->id}/split", ['parts' => array_map(fn (array $p): array => ['category_id' => $this->office->category($p[0]), 'amount_paise' => $p[1]], $parts)]);
    $this->all = fn () => $this->office->in(fn () => Expense::query()->with('category', 'voucher')->orderBy('created_at')->orderByDesc('amount_paise')->get());
});

it('splits one bill so that the parts are exactly the bill', function (): void {
    $e = $this->office->expense(['amount_paise' => 100_000, 'gst_paise' => 10_001, 'bill_number' => 'B1', 'no_bill_reason' => 'x']);
    ($this->split)($e, [['pantry', 50_000], ['stationery', 40_000]])->assertSessionHasErrors('parts');
    ($this->split)($e, [['pantry', 100_000]])->assertSessionHasErrors();
    ($this->split)($e, [['pantry', 33_333], ['stationery', 33_333], ['tea', 33_334]])->assertSessionHasNoErrors();
    $all = ($this->all)();
    expect($all)->toHaveCount(3)->and($all->sum('amount_paise'))->toBe(100_000)->and($all->sum('gst_paise'))->toBe(10_001)
        ->and($all->pluck('category.code')->sort()->values()->all())->toBe(['pantry', 'stationery', 'tea'])->and($all->whereNotNull('split_from')->pluck('split_from')->unique()->all())->toBe([$e->id])
        ->and($all->pluck('voucher.number')->unique())->toHaveCount(3);
    // The parts are not duplicates of each other.
    $part = $all->firstWhere('split_from', $e->id);
    $this->put("{$this->office->url}/expenses/{$part->id}", $this->office->form(['amount_paise' => 33_333, 'bill_number' => 'B1', 'category_id' => $part->category_id]))->assertSessionHasNoErrors();
    $this->get("{$this->office->url}/expenses/{$e->id}")->assertInertia(fn ($page) => $page->has('parts', 2));
});
