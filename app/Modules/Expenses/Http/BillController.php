<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Http;

use App\Modules\Companies\Enums\Ability;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Support\CurrentMember;
use App\Modules\Documents\Actions\StoreDocument;
use App\Modules\Documents\Models\Document;
use App\Modules\Expenses\Actions\AddBill;
use App\Modules\Expenses\Enums\ExpenseStatus;
use App\Modules\Expenses\Events\ExpenseSettled;
use App\Modules\Expenses\Models\Expense;
use App\Modules\Expenses\Support\ExpenseView;
use App\Modules\History\History;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final readonly class BillController
{
    public function __construct(private CurrentMember $member) {}

    /** Bills that were sent but not finished. */
    public function inbox(ExpenseView $view): Response
    {
        $drafts = Expense::query()->visible()->where('status', ExpenseStatus::Draft)->whereNull('cancelled_at')
            ->with('payee', 'category', 'adder', 'bill', 'voucher')->oldest()->limit(200)->get();

        return Inertia::render('expenses/inbox', [
            'drafts' => $drafts->map(fn (Expense $e): array => [...$view->line($e), 'file' => $e->bill?->name, 'reading' => $e->bill?->reading])->all(),
            'address' => Company::query()->findOrFail($this->member->get()->company_id)->billAddress(),
            'whatsapp' => config('services.whatsapp.number'),
            'isReading' => $drafts->contains(fn (Expense $e): bool => $e->bill?->reading === 'waiting'),
        ]);
    }

    public function store(Request $request, string $company, StoreDocument $store, AddBill $add): RedirectResponse
    {
        /** @var list<UploadedFile> $files */
        $files = $request->validate(['files' => ['required', 'array', 'max:30'], 'files.*' => $this->fileRules()], $this->words())['files'];
        $drafts = array_map(fn (UploadedFile $file): Expense => $add->handle($store->upload($file), $this->member->userId()), $files);

        return count($drafts) === 1
            ? to_route('expenses.edit', [$company, $drafts[0]->id])
            : to_route('bills', $company)->with('done', count($drafts).' bills added. We are reading them.');
    }

    /** Adds a bill to an expense that had none. */
    public function attach(Request $request, string $company, string $id, StoreDocument $store, History $history): RedirectResponse
    {
        $request->validate(['file' => ['required', ...$this->fileRules()]], $this->words());
        $expense = Expense::query()->visible()->findOrFail($id);
        abort_unless($this->member->may(Ability::SeeAllExpenses) || $expense->added_by === $this->member->userId(), 403);
        /** @var UploadedFile $file */
        $file = $request->file('file');
        $bill = $store->upload($file);
        $bill->update(['reading' => 'done']);
        $expense->update(['bill_id' => $bill->id]);
        ExpenseSettled::dispatch($expense);
        $history->record('expense.bill_added', $expense, after: ['name' => $expense->payee?->name, 'amount_paise' => $expense->amount_paise]);

        return back()->with('done', 'Bill added.');
    }

    /** A bill is as private as the expense it belongs to. */
    public function file(Request $request, string $company, string $id): StreamedResponse
    {
        $expense = Expense::query()->visible()->with('bill')->whereNotNull('bill_id')->findOrFail($id);
        /** @var Document $bill */
        $bill = $expense->bill;
        $preview = $request->boolean('preview') && $bill->preview_path !== null;

        return Storage::disk(Document::disk())->response($preview ? $bill->preview_path : $bill->path, $bill->name, [
            'Content-Type' => $preview ? 'image/png' : $bill->mime,
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    /** @return list<string> */
    private function fileRules(): array
    {
        return ['file', 'mimetypes:'.implode(',', array_keys(StoreDocument::TYPES)), 'max:'.config('documents.max_kilobytes')];
    }

    /** @return array<string, string> */
    private function words(): array
    {
        return [
            'files.required' => 'Choose a photo or a PDF.', 'file.required' => 'Choose a photo or a PDF.',
            'files.max' => 'Add up to 30 bills at a time.',
            'files.*.mimetypes' => 'Send a photo (JPG or PNG) or a PDF.', 'file.mimetypes' => 'Send a photo (JPG or PNG) or a PDF.',
            'files.*.max' => 'This file is too large. The limit is 15 MB.', 'file.max' => 'This file is too large. The limit is 15 MB.',
            'files.*.uploaded' => 'This file did not arrive. Please try again.', 'file.uploaded' => 'This file did not arrive. Please try again.',
        ];
    }
}
