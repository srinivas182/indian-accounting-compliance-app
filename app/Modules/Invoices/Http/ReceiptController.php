<?php

declare(strict_types=1);

namespace App\Modules\Invoices\Http;

use App\Modules\Documents\Actions\StoreDocument;
use App\Modules\Documents\Models\Document;
use App\Modules\History\History;
use App\Modules\Invoices\Models\Receipt;
use App\Support\Files\CsvDownload;
use App\Support\India\FiscalYear;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Details of money that came: bank certificates, bank charges, and tax the customers cut. */
final readonly class ReceiptController
{
    public function __construct(private History $history) {}

    public function fira(Request $request, string $company, string $id, StoreDocument $store): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'mimetypes:'.implode(',', array_keys(StoreDocument::TYPES)), 'max:'.config('documents.max_kilobytes')]], ['file.*' => 'Send the certificate as a PDF or photo, up to 15 MB.']);
        $receipt = Receipt::query()->with('invoice')->whereNull('cancelled_at')->findOrFail($id);
        /** @var UploadedFile $file */
        $file = $request->file('file');
        $document = $store->upload($file);
        $document->update(['reading' => 'done']);
        $receipt->update(['fira_id' => $document->id]);
        $this->history->record('fira.added', $receipt, after: ['number' => $receipt->invoice->number]);

        return back()->with('done', 'Certificate added.');
    }

    public function firaFile(string $company, string $id): StreamedResponse
    {
        $document = Document::query()->findOrFail(Receipt::query()->whereNotNull('fira_id')->findOrFail($id)->fira_id);

        return Storage::disk(Document::disk())->response($document->path, $document->name, ['Content-Type' => $document->mime, 'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox"]);
    }

    /** Splits bank charges off the exchange difference of a foreign payment. */
    public function charges(Request $request, string $company, string $id): RedirectResponse
    {
        $data = $request->validate(['charges_paise' => ['required', 'integer', 'min:0', 'max:100000000000']], ['charges_paise.*' => 'Enter the charges.']);
        $receipt = Receipt::query()->with('invoice')->whereNull('cancelled_at')->findOrFail($id);

        if ($receipt->invoice->currency === 'INR') {
            throw ValidationException::withMessages(['charges_paise' => 'Only foreign payments have this.']);
        }

        // The total difference stays the same. Only its two parts move.
        $receipt->update(['charges_paise' => $data['charges_paise'], 'exchange_paise' => $receipt->exchange_paise - $receipt->charges_paise + $data['charges_paise']]);

        return back()->with('done', 'Saved.');
    }

    public function tds(Request $request): Response
    {
        $year = $this->year($request);
        $rows = $this->cut($year);

        return Inertia::render('invoices/tds', [
            'year' => $year->name(),
            'starts' => $year->starts,
            'totalPaise' => (int) $rows->sum('tds_paise'),
            'customers' => array_values($rows->groupBy(fn (Receipt $r): string => $r->invoice->customer->name)->map(fn (Collection $of, string $name): array => [
                'name' => $name, 'gstin' => $of->first()?->invoice->customer->gstin, 'tdsPaise' => (int) $of->sum('tds_paise'),
                'list' => $of->map(fn (Receipt $r): array => ['id' => $r->id, 'invoiceId' => $r->invoice_id, 'number' => $r->invoice->number, 'dated' => $r->dated->format('j M Y'), 'tdsPaise' => $r->tds_paise])->all(),
            ])->sortByDesc('tdsPaise')->all()),
        ]);
    }

    public function downloadTds(Request $request, CsvDownload $csv): StreamedResponse
    {
        $year = $this->year($request);

        return $csv->send("tds-cut-by-customers-{$year->name()}.csv", ['Customer', 'GSTIN', 'Invoice', 'Invoice date', 'Invoice before tax', 'Payment date', 'TDS'], function () use ($year): iterable {
            foreach ($this->cut($year) as $r) {
                yield [$r->invoice->customer->name, $r->invoice->customer->gstin, $r->invoice->number, $r->invoice->dated->toDateString(), CsvDownload::rupees($r->invoice->net), $r->dated->toDateString(), CsvDownload::rupees($r->tds_paise)];
            }
        });
    }

    private function year(Request $request): FiscalYear
    {
        $starts = $request->integer('year');

        return FiscalYear::of($starts >= 2017 && $starts <= 2100 ? CarbonImmutable::create($starts, 6, 1) ?? now() : now('Asia/Kolkata'));
    }

    /** @return Collection<int, Receipt> */
    private function cut(FiscalYear $year): Collection
    {
        return Receipt::query()->with('invoice.customer')->whereNull('cancelled_at')->where('tds_paise', '>', 0)->whereBetween('dated', [$year->first()->toDateString(), $year->last()->toDateString()])->orderBy('dated')->get();
    }
}
