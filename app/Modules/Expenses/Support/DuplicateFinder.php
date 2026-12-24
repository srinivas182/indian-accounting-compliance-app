<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

use App\Modules\Documents\Models\Document;
use App\Modules\Documents\Reading\PictureLook;
use App\Modules\Expenses\Models\Expense;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/** Finds the same bill sent before: the same file, another photo of it, or the same details typed by someone else. */
final class DuplicateFinder
{
    /**
     * Parts of one bill that was split are not duplicates of each other.
     *
     * @return list<string>
     */
    private function parts(string $selfId): array
    {
        $root = Expense::query()->whereKey($selfId)->value('split_from') ?? $selfId;

        return array_values(Expense::query()->where('split_from', $root)->pluck('id')->push($root)->all());
    }

    /** Returns the older expense, and why it looks the same. */
    public function find(?string $selfId, ?string $billId, ?string $payeeId, ?int $amountPaise, ?string $spentOn, ?string $billNumber): ?Duplicate
    {
        $others = fn (): Builder => Expense::query()->whereNull('cancelled_at')->when($selfId, fn (Builder $q) => $q->whereKeyNot($selfId)->whereNotIn('id', $this->parts((string) $selfId)));
        $bill = $billId === null ? null : Document::query()->find($billId);

        if ($bill !== null) {
            $same = $others()->where('bill_id', '!=', $bill->id)->whereIn('bill_id', Document::query()->select('id')->where('sha256', $bill->sha256))->oldest()->first();

            if ($same instanceof Expense) {
                return new Duplicate($same, 'This file was sent before.');
            }
        }

        if ($payeeId !== null && filled($billNumber)) {
            $same = $others()->where('payee_id', $payeeId)->whereRaw('lower(bill_number) = ?', [mb_strtolower((string) $billNumber)])->oldest()->first();

            if ($same instanceof Expense) {
                return new Duplicate($same, 'This shop already has a bill with the same number.');
            }
        }

        $look = $bill?->look;

        if ($bill !== null && $look !== null && $amountPaise !== null) {
            $photos = Document::query()->whereKeyNot($bill->id)->whereNotNull('look')->where('created_at', '>', now()->subDays(120))->latest()->limit(3000)->pluck('look', 'id');
            $alike = $photos->filter(fn (mixed $look): bool => PictureLook::difference($look, (string) $look) <= PictureLook::SAME)->keys();
            $same = $alike->isEmpty() ? null : $others()->whereIn('bill_id', $alike)->where('amount_paise', $amountPaise)->oldest()->first();

            if ($same instanceof Expense) {
                return new Duplicate($same, 'This looks like another photo of the same bill.');
            }
        }

        if ($payeeId !== null && $amountPaise !== null && $spentOn !== null) {
            $day = Carbon::parse($spentOn);
            $same = $others()->where('payee_id', $payeeId)->where('amount_paise', $amountPaise)
                ->whereBetween('spent_on', [$day->copy()->subDays(3)->toDateString(), $day->copy()->addDays(3)->toDateString()])->oldest()->first();

            // Two different bill numbers are two different bills.
            if ($same instanceof Expense && (blank($same->bill_number) || blank($billNumber))) {
                return new Duplicate($same, 'The same amount was paid to the same shop in the same days.');
            }
        }

        return null;
    }
}
