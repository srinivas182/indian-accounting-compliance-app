<?php

declare(strict_types=1);

namespace App\Modules\Invoices\Http;

use App\Modules\Invoices\Models\Invoice;
use App\Modules\Invoices\Support\InvoicePaper;
use App\Support\Company\CompanyContext;
use App\Support\Pdf\Pdf;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/** What the customer opens from the email. It shows this one invoice and nothing else. */
final readonly class PublicInvoiceController
{
    public function __construct(private CompanyContext $context, private InvoicePaper $paper, private Pdf $pdf) {}

    public function __invoke(string $companyId, string $token): Response
    {
        abort_unless(Str::isUuid($companyId) && strlen($token) === 40, 404);

        return $this->context->run($companyId, function () use ($token): Response {
            $invoice = Invoice::query()->final()->with('customer', 'lines', 'against')->where('public_token', $token)->firstOrFail();

            return $this->pdf->response($this->paper->pdf($invoice), $this->paper->fileName($invoice))->header('X-Robots-Tag', 'noindex');
        });
    }
}
