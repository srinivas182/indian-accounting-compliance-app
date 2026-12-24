<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Actions;

use App\Modules\Documents\Models\Document;
use App\Modules\Expenses\Enums\ExpenseStatus;
use App\Modules\Expenses\Models\Expense;
use App\Modules\Expenses\Models\Payee;
use App\Modules\Expenses\Support\CategoryGuesser;
use Illuminate\Support\Carbon;

/** Puts what was read into the draft. Anything the person typed already stays. */
final readonly class FillFromBill
{
    public function __construct(private CategoryGuesser $guesser) {}

    public function handle(Document $document): void
    {
        $facts = $document->billFacts();

        foreach (Expense::query()->where('bill_id', $document->id)->where('status', ExpenseStatus::Draft)->get() as $draft) {
            $payee = $facts->sellerGstin === null ? null : Payee::query()->where('gstin', $facts->sellerGstin)->first();
            $payee ??= $facts->seller === null ? null : Payee::named($facts->seller);

            if ($payee !== null && $payee->gstin === null && $facts->sellerGstin !== null) {
                $payee->update(['gstin' => $facts->sellerGstin]);
            }

            $draft->payee_id ??= $payee?->id;
            $draft->category_id ??= $this->guesser->guess((string) $facts->seller, $payee)?->id;
            $draft->spent_on ??= $facts->date === null ? null : Carbon::parse($facts->date);
            // An amount in dollars is not an amount in rupees.
            $draft->amount_paise ??= $facts->isForeign() ? null : $facts->totalPaise;
            $draft->gst_paise ??= $facts->gstPaise !== null && $facts->gstPaise < ($draft->amount_paise ?? 0) ? $facts->gstPaise : null;
            $draft->due_on ??= $facts->dueOn === null ? null : Carbon::parse($facts->dueOn);
            $draft->bill_number ??= $facts->number;
            $draft->save();
        }
    }
}
