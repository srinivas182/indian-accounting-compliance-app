<?php

declare(strict_types=1);

namespace App\Modules\Invoices\Support;

use App\Modules\Invoices\Models\Invoice;
use App\Modules\Invoices\Models\Receipt;
use App\Support\Money\Money;

/** Invoices that customers still have to pay, the oldest first. Three queries, however many invoices there are. */
final class Receivables
{
    /** @return list<array{invoice: Invoice, left: int, leftPaise: int, lateDays: int}> "left" is in the invoice currency */
    public static function open(): array
    {
        $notes = Invoice::query()->final()->whereNotNull('against_id')->selectRaw("against_id, sum(case kind when 'credit_note' then -total else total end) as sum")->groupBy('against_id')->toBase()->pluck('sum', 'against_id');
        $came = Receipt::query()->whereNull('cancelled_at')->selectRaw('invoice_id, sum(settles) as sum')->groupBy('invoice_id')->toBase()->pluck('sum', 'invoice_id');
        $today = now('Asia/Kolkata')->toDateString();
        $open = [];

        foreach (Invoice::query()->final()->where('kind', 'invoice')->with('customer')->orderByRaw('coalesce(due_on, dated)')->get() as $invoice) {
            $left = $invoice->total + (int) ($notes[$invoice->id] ?? 0) - (int) ($came[$invoice->id] ?? 0);

            if ($left > 0) {
                $open[] = [
                    'invoice' => $invoice, 'left' => $left, 'leftPaise' => Money::share($left, $invoice->inr_rate_micros, 1_000_000),
                    'lateDays' => $invoice->due_on === null ? 0 : max(0, (int) $invoice->due_on->diffInDays($today)),
                ];
            }
        }

        return $open;
    }
}
