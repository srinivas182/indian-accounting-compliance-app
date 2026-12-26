<?php

declare(strict_types=1);

namespace App\Modules\Vouchers\Http;

use App\Modules\Expenses\Models\Expense;
use App\Modules\Vouchers\Models\Voucher;
use App\Support\Pdf\Pdf;
use Illuminate\Http\Response;

final readonly class VoucherController
{
    public function __construct(private Pdf $pdf) {}

    public function show(string $company, string $id): Response
    {
        $voucher = Voucher::query()->findOrFail($id);
        // As private as its expense.
        Expense::query()->visible()->findOrFail($voucher->expense_id);

        return $this->pdf->response($this->bytes($voucher), "Voucher-{$voucher->number}.pdf");
    }

    public function bytes(Voucher $voucher): string
    {
        return $this->pdf->make('pdf.voucher', [
            'number' => $voucher->number,
            'dated' => $voucher->dated->format('j F Y'),
            'madeOn' => $voucher->created_at->timezone('Asia/Kolkata')->format('j F Y'),
            'shows' => $voucher->shows,
            'ended' => match ($voucher->ended_why) {
                null => null,
                'bill_arrived' => 'Replaced by a bill',
                'cancelled' => 'Cancelled',
                default => 'Replaced by a newer voucher',
            },
        ]);
    }
}
