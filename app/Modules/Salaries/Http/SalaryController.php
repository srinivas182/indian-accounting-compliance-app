<?php

declare(strict_types=1);

namespace App\Modules\Salaries\Http;

use App\Modules\Bank\Models\BankLine;
use App\Modules\Documents\Actions\StoreDocument;
use App\Modules\Documents\Models\Document;
use App\Modules\Expenses\Models\Category;
use App\Modules\History\History;
use App\Modules\Salaries\Models\SalarySheet;
use App\Modules\Salaries\SalaryReader;
use App\Support\Company\CompanyContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/** Only the owner, and people the owner chose, reach this page. */
final readonly class SalaryController
{
    public function __construct(private CompanyContext $context, private History $history) {}

    public function index(): Response
    {
        return Inertia::render('salaries/index', [
            'thisMonth' => now('Asia/Kolkata')->format('Y-m'),
            'sheets' => SalarySheet::query()->whereNull('removed_at')->orderByDesc('month')->limit(36)->get()->map(function (SalarySheet $s): array {
                $paid = self::paidFor(CarbonImmutable::parse($s->month));

                return ['id' => $s->id, 'month' => $s->month->format('F Y'), 'people' => $s->people, 'totalPaise' => $s->total_paise, 'paidPaise' => $paid, 'rows' => $s->rows];
            })->all(),
        ]);
    }

    public function store(Request $request, StoreDocument $store, SalaryReader $reader): RedirectResponse
    {
        $request->validate(['month' => ['required', 'date_format:Y-m', 'before_or_equal:'.now('Asia/Kolkata')->format('Y-m')], 'file' => ['required', 'file', 'max:5120']], ['month.*' => 'Choose the month.', 'file.*' => 'Choose the salary sheet, in Excel or CSV.']);
        /** @var UploadedFile $file */
        $file = $request->file('file');

        try {
            $rows = $reader->read($file->getRealPath());
            $document = $rows === [] ? null : $store->statement($file);
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['file' => $e->getMessage()]);
        } catch (Throwable) {
            throw ValidationException::withMessages(['file' => 'We could not open this file. Send it as Excel or CSV.']);
        }

        if ($document === null) {
            throw ValidationException::withMessages(['file' => 'We need a column with names and one with "Net pay" or "Amount".']);
        }

        $month = CarbonImmutable::parse($request->string('month')->toString().'-01');
        SalarySheet::query()->whereNull('removed_at')->whereDate('month', $month)->update(['removed_at' => now()]);
        $sheet = SalarySheet::create(['document_id' => $document->id, 'added_by' => $this->context->userId(), 'month' => $month->toDateString(), 'people' => count($rows), 'total_paise' => array_sum(array_column($rows, 'paise')), 'rows' => $rows]);
        $this->history->record('salary.added', $sheet, after: ['name' => $month->format('F Y')]);

        return back()->with('done', "{$month->format('F Y')} saved, {$sheet->people} people.");
    }

    public function file(string $company, string $id): StreamedResponse
    {
        $document = Document::query()->findOrFail(SalarySheet::query()->findOrFail($id)->document_id);

        return Storage::disk(Document::disk())->download($document->path, $document->name);
    }

    /** Salary lines in the bank, from the 20th of the month to the 19th of the next one. */
    public static function paidFor(CarbonImmutable $month): int
    {
        return -(int) BankLine::query()->whereIn('category_id', Category::query()->where('code', 'salaries')->select('id'))
            ->whereBetween('dated', [$month->day(20)->toDateString(), $month->addMonthNoOverflow()->day(19)->toDateString()])->sum('amount_paise');
    }
}
