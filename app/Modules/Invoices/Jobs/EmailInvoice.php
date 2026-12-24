<?php

declare(strict_types=1);

namespace App\Modules\Invoices\Jobs;

use App\Modules\Companies\Models\Company;
use App\Modules\Invoices\Mail\InvoiceMail;
use App\Modules\Invoices\Models\Invoice;
use App\Modules\Invoices\Support\InvoicePaper;
use App\Support\Company\CompanyContext;
use App\Support\Money\Money;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

final class EmailInvoice implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    /** @var list<int> */
    public array $backoff = [30, 300, 1800];

    public function __construct(public readonly string $companyId, public readonly string $invoiceId, public readonly ?string $answerTo, public readonly bool $isReminder = false) {}

    public function handle(CompanyContext $context, InvoicePaper $paper): void
    {
        $context->run($this->companyId, function () use ($paper): void {
            $invoice = Invoice::query()->with('lines', 'customer', 'against')->findOrFail($this->invoiceId);
            $left = $invoice->kind === 'invoice' ? $invoice->leftToPay() : $invoice->total;

            if ($invoice->customer->email === null || ($this->isReminder && $left <= 0)) {
                return;
            }

            $company = Company::query()->findOrFail($this->companyId)->name;
            $amount = Money::format($left, $invoice->currency);
            $title = $paper->data($invoice)['title'];
            $title = is_string($title) ? $title : 'Invoice';
            $due = $invoice->due_on?->format('j F Y');
            $words = $this->isReminder
                ? ["Dear {$invoice->customer->name},", "This is a friendly reminder. {$amount} is still open on invoice {$invoice->number}".($due === null ? '.' : ", due on {$due}."), 'If you have paid already, please ignore this email. Thank you.']
                : ["Dear {$invoice->customer->name},", 'Please find '.lcfirst($title)." {$invoice->number} for ".Money::format($invoice->total, $invoice->currency).($due === null || $invoice->kind !== 'invoice' ? '.' : ", to be paid by {$due}."), 'Thank you for your business.'];

            Mail::to($invoice->customer->email)->send(new InvoiceMail(
                $company, $this->answerTo, $this->isReminder ? "Reminder: invoice {$invoice->number} from {$company}" : "{$title} {$invoice->number} from {$company}",
                $words, route('invoice.public', ['companyId' => $this->companyId, 'token' => $invoice->public_token]), $paper->pdf($invoice), $paper->fileName($invoice),
            ));

            $invoice->update($this->isReminder ? ['last_reminded_at' => now(), 'reminders' => $invoice->reminders + 1] : ['sent_at' => now()]);
        });
    }
}
