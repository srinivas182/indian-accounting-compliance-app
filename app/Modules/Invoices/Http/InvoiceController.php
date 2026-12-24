<?php

declare(strict_types=1);

namespace App\Modules\Invoices\Http;

use App\Modules\Bank\Matching\Matcher;
use App\Modules\Companies\Enums\Ability;
use App\Modules\Companies\Support\CurrentMember;
use App\Modules\History\History;
use App\Modules\Identity\Models\User;
use App\Modules\Invoices\Actions\MakeFinal;
use App\Modules\Invoices\Actions\RecordReceipt;
use App\Modules\Invoices\Actions\SaveDraft;
use App\Modules\Invoices\Jobs\EmailInvoice;
use App\Modules\Invoices\Models\Customer;
use App\Modules\Invoices\Models\Invoice;
use App\Modules\Invoices\Models\InvoiceLine;
use App\Modules\Invoices\Models\Receipt;
use App\Modules\Invoices\Support\InvoicePaper;
use App\Modules\Invoices\Support\ServiceCodes;
use App\Modules\Questions\QuestionView;
use App\Modules\Settings\Settings;
use App\Support\Company\CompanyContext;
use App\Support\India\Countries;
use App\Support\India\States;
use App\Support\Money\Money;
use App\Support\Pdf\Pdf;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as FileResponse;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final readonly class InvoiceController
{
    public function __construct(private CompanyContext $context, private Settings $settings, private InvoicePaper $paper, private CurrentMember $member) {}

    public function index(): Response
    {
        $invoices = Invoice::query()->with('customer')->orderByRaw("status = 'draft' desc")->orderByDesc('dated')->orderByDesc('number')->limit(500)->get();
        $rows = $invoices->map($this->line(...))->all();

        return Inertia::render('invoices/index', [
            'invoices' => $rows,
            'openPaise' => (int) array_sum(array_column($rows, 'leftPaise')),
            'latePaise' => (int) array_sum(array_map(fn (array $r): int => $r['lateDays'] > 0 ? $r['leftPaise'] : 0, $rows)),
        ]);
    }

    public function create(Request $request): Response
    {
        return $this->form(null, $request->string('customer')->toString());
    }

    public function edit(string $company, string $id): Response
    {
        return $this->form($this->draft($id));
    }

    public function store(Request $request, string $company, SaveDraft $save): RedirectResponse
    {
        [$details, $lines] = $this->details($request, null);
        $invoice = $save->handle(new Invoice, [...$details, 'made_by' => $this->context->userId()], $lines);

        return to_route('invoices.show', [$company, $invoice->id]);
    }

    public function update(Request $request, string $company, string $id, SaveDraft $save): RedirectResponse
    {
        $invoice = $this->draft($id);
        [$details, $lines] = $this->details($request, $invoice);
        $save->handle($invoice, $details, $lines);

        return to_route('invoices.show', [$company, $id]);
    }

    public function show(string $company, string $id, MakeFinal $final, QuestionView $questions): Response
    {
        $invoice = Invoice::query()->with('customer', 'lines', 'against')->findOrFail($id);
        $isInvoice = $invoice->kind === 'invoice';

        return Inertia::render('invoices/show', [
            'questions' => $questions->about($invoice),
            'invoice' => [
                ...$this->line($invoice),
                'explain' => $invoice->supply?->explain(),
                'customerId' => $invoice->customer_id,
                'customerEmail' => $invoice->customer->email,
                'left' => $isInvoice && $invoice->isFinal() ? $invoice->leftToPay() : 0,
                'sentAt' => $invoice->sent_at?->timezone('Asia/Kolkata')->format('j M Y, g:i a'),
                'reminders' => $invoice->reminders,
                'againstId' => $invoice->against_id,
                'inrRateMicros' => $invoice->inr_rate_micros,
                'publicUrl' => $invoice->public_token === null ? null : route('invoice.public', ['companyId' => $company, 'token' => $invoice->public_token]),
            ],
            'paper' => $this->paper->data($invoice),
            'problems' => $invoice->isFinal() ? [] : $final->problems($invoice),
            'canMake' => $this->member->may(Ability::MakeInvoices),
            'today' => now('Asia/Kolkata')->toDateString(),
            'receipts' => Receipt::query()->where('invoice_id', $id)->oldest('dated')->get()->map(fn (Receipt $r): array => [
                'id' => $r->id, 'dated' => $r->dated->format('j M Y'), 'receivedPaise' => $r->received_paise, 'tdsPaise' => $r->tds_paise, 'chargesPaise' => $r->charges_paise,
                'exchangePaise' => $r->exchange_paise, 'settles' => Money::format($r->settles, $invoice->currency), 'reference' => $r->reference, 'cancelled' => $r->cancelled_at !== null, 'hasFira' => $r->fira_id !== null,
            ])->all(),
            'noteList' => Invoice::query()->with('customer')->where('against_id', $id)->oldest()->get()->map($this->line(...))->all(),
        ]);
    }

    public function destroy(string $company, string $id): RedirectResponse
    {
        $this->draft($id)->delete();

        return to_route('invoices', $company)->with('done', 'Draft thrown away.');
    }

    public function makeFinal(string $company, string $id, MakeFinal $final, Matcher $matcher): RedirectResponse
    {
        try {
            $invoice = $final->handle(Invoice::query()->findOrFail($id));
        } catch (DomainException $e) {
            throw ValidationException::withMessages(['invoice' => $e->getMessage()]);
        }

        // The money may have come before the invoice was made.
        $invoice->currency === 'INR' && $invoice->kind === 'invoice' ? $matcher->sameAmount($invoice->total) : null;

        return back()->with('done', "{$invoice->number} is ready. Now send it.");
    }

    public function send(Request $request, string $company, string $id): RedirectResponse
    {
        $invoice = Invoice::query()->final()->with('customer')->findOrFail($id);
        $data = $request->validate(['email' => ['required', 'email', 'max:255']], ['email.*' => 'Enter the email of your customer.']);
        $invoice->customer->update(['email' => mb_strtolower($data['email'])]);
        /** @var User $user */
        $user = $request->user();
        EmailInvoice::dispatch($company, $id, $user->email)->afterCommit();

        return back()->with('done', "On its way to {$data['email']}.");
    }

    /** Sent on WhatsApp or by hand. */
    public function markSent(string $company, string $id): RedirectResponse
    {
        Invoice::query()->final()->findOrFail($id)->update(['sent_at' => now()]);

        return back()->with('done', 'Marked as sent.');
    }

    public function pdf(string $company, string $id, Pdf $pdf): FileResponse
    {
        $invoice = Invoice::query()->with('customer', 'lines', 'against')->findOrFail($id);

        return $pdf->response($this->paper->pdf($invoice), $this->paper->fileName($invoice));
    }

    /** Starts a credit or debit note as a copy of the invoice. The person lowers it to the right amount. */
    public function note(Request $request, string $company, string $id, SaveDraft $save): RedirectResponse
    {
        $data = $request->validate(['kind' => ['required', Rule::in(['credit_note', 'debit_note'])], 'reason' => ['required', 'string', 'max:200']], ['reason.required' => 'Say why. It is printed on the note.']);
        $invoice = Invoice::query()->final()->where('kind', 'invoice')->with('lines')->findOrFail($id);
        $note = $save->handle(new Invoice, [
            'kind' => $data['kind'], 'reason' => $data['reason'], 'against_id' => $invoice->id, 'customer_id' => $invoice->customer_id, 'made_by' => $this->context->userId(),
            'dated' => now('Asia/Kolkata')->toDateString(), 'currency' => $invoice->currency, 'inr_rate_micros' => $invoice->inr_rate_micros,
        ], array_values($invoice->lines->map(fn (InvoiceLine $l): array => ['description' => $l->description, 'sac' => $l->sac, 'quantity_thousandths' => $l->quantity_thousandths, 'unit' => $l->unit, 'rate' => $l->rate, 'gst_rate_hundredths' => $l->gst_rate_hundredths])->all()));

        return to_route('invoices.edit', [$company, $note->id]);
    }

    public function receive(Request $request, string $company, string $id, RecordReceipt $record, Matcher $matcher): RedirectResponse
    {
        $data = $request->validate([
            'dated' => ['required', 'date_format:Y-m-d', 'after:2015-01-01', 'before_or_equal:'.now('Asia/Kolkata')->toDateString()],
            'received_paise' => ['required', 'integer', 'min:0', 'max:1000000000000'],
            'tds_paise' => ['nullable', 'integer', 'min:0', 'max:1000000000000'],
            'charges_paise' => ['nullable', 'integer', 'min:0', 'max:1000000000000'],
            'settles' => ['nullable', 'integer', 'min:1', 'max:1000000000000'],
            'reference' => ['nullable', 'string', 'max:60'],
        ], ['received_paise.*' => 'Enter the rupees that reached your bank.', 'dated.*' => 'Enter a date, not in the future.', 'settles.*' => 'Enter how much of the invoice was paid.']);

        try {
            $receipt = $record->handle(Invoice::query()->findOrFail($id), $data['dated'], $data['received_paise'], $data['tds_paise'] ?? 0, $data['charges_paise'] ?? 0, $data['settles'] ?? null, $data['reference'] ?? null);
        } catch (DomainException $e) {
            throw ValidationException::withMessages(['received_paise' => $e->getMessage()]);
        }

        $matcher->sameAmount($receipt->received_paise);

        return back()->with('done', 'Payment saved.')->with('undo', route('invoices.receipt.cancel', [$company, $receipt->id]));
    }

    public function cancelReceipt(string $company, string $id, History $history): RedirectResponse
    {
        $receipt = Receipt::query()->with('invoice.customer')->whereNull('cancelled_at')->findOrFail($id);
        $receipt->update(['cancelled_at' => now()]);
        $history->record('receipt.cancelled', $receipt, after: ['name' => $receipt->invoice->customer->name, 'number' => $receipt->invoice->number, 'amount_paise' => $receipt->received_paise]);

        return back()->with('done', 'Payment removed.');
    }

    /** @return array{id: string, kind: string, number: string|null, customer: string, dated: string, due: string|null, total: string, currency: string, leftPaise: int, lateDays: int, state: string} */
    private function line(Invoice $invoice): array
    {
        $left = $invoice->isFinal() && $invoice->kind === 'invoice' ? $invoice->leftToPay() : 0;
        $late = $left > 0 && $invoice->due_on !== null ? (int) max(0, $invoice->due_on->startOfDay()->diffInDays(CarbonImmutable::parse(now('Asia/Kolkata')->toDateString()), false)) : 0;

        return [
            'id' => $invoice->id,
            'kind' => $invoice->kind,
            'number' => $invoice->number,
            'customer' => $invoice->customer->name,
            'dated' => $invoice->dated->format('j M Y'),
            'due' => $invoice->due_on?->format('j M Y'),
            'total' => Money::format($invoice->total, $invoice->currency),
            'currency' => $invoice->currency,
            'leftPaise' => Money::share($left, $invoice->inr_rate_micros, 1_000_000),
            'lateDays' => $late,
            'state' => match (true) {
                ! $invoice->isFinal() => 'draft',
                $invoice->kind !== 'invoice' => 'note',
                $left <= 0 => 'paid',
                $late > 0 => 'late',
                $left < $invoice->total => 'part',
                $invoice->sent_at === null => 'not_sent',
                default => 'sent',
            },
        ];
    }

    private function form(?Invoice $invoice, string $customerId = ''): Response
    {
        $today = now('Asia/Kolkata');

        return Inertia::render('invoices/form', [
            'customers' => Customer::query()->orderBy('name')->get()->map(fn (Customer $c): array => $c->only('id', 'name', 'currency', 'country'))->all(),
            'services' => ServiceCodes::options(),
            'states' => States::options(),
            'countries' => Countries::options(),
            'currencies' => array_keys(Money::SIGNS),
            'against' => $invoice?->against?->number,
            'invoice' => $invoice === null ? [
                'id' => null, 'kind' => 'invoice', 'customerId' => Str::isUuid($customerId) && Customer::query()->whereKey($customerId)->exists() ? $customerId : '', 'dated' => $today->toDateString(),
                'dueOn' => $today->copy()->addDays($this->settings->int('payment_terms_days'))->toDateString(),
                'rate' => '', 'notes' => $this->settings->text('invoice_notes'), 'poNumber' => '', 'reason' => '', 'lines' => [],
            ] : [
                'id' => $invoice->id, 'kind' => $invoice->kind, 'customerId' => $invoice->customer_id, 'dated' => $invoice->dated->toDateString(), 'dueOn' => $invoice->due_on?->toDateString() ?? '',
                'rate' => $invoice->currency === 'INR' ? '' : (string) ($invoice->inr_rate_micros / 1_000_000), 'notes' => $invoice->notes ?? '', 'poNumber' => $invoice->po_number ?? '', 'reason' => $invoice->reason ?? '',
                'lines' => $invoice->lines()->get()->map(fn (InvoiceLine $l): array => ['description' => $l->description, 'sac' => $l->sac ?? '', 'quantity' => (string) ($l->quantity_thousandths / 1000), 'rate' => $l->rate, 'gst' => (string) $l->gst_rate_hundredths])->all(),
            ],
        ]);
    }

    public function suggestCode(Request $request): JsonResponse
    {
        return response()->json(['sac' => ServiceCodes::suggest($request->string('for')->limit(500, '')->toString())]);
    }

    private function draft(string $id): Invoice
    {
        $invoice = Invoice::query()->with('against')->findOrFail($id);
        abort_if($invoice->isFinal(), 403, 'A final invoice cannot be changed.');

        return $invoice;
    }

    /** @return array{0: array<string, mixed>, 1: list<array{description: string, sac: string|null, quantity_thousandths: int, unit: string|null, rate: int, gst_rate_hundredths: int}>} */
    private function details(Request $request, ?Invoice $draft): array
    {
        $isNote = $draft !== null && $draft->against_id !== null;
        $data = $request->validate([
            'customer_id' => [Rule::requiredIf(! $isNote), 'nullable', 'uuid', Rule::exists(Customer::class, 'id')],
            'dated' => ['required', 'date_format:Y-m-d', 'after:2017-06-30'],
            'due_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:dated'],
            'inr_rate' => ['nullable', 'numeric', 'gt:0', 'lt:1000'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'po_number' => ['nullable', 'string', 'max:60'],
            'reason' => [Rule::requiredIf($isNote), 'nullable', 'string', 'max:200'],
            'lines' => ['required', 'array', 'min:1', 'max:100'],
            'lines.*.description' => ['required', 'string', 'max:500'],
            'lines.*.sac' => ['nullable', 'regex:/^\d{4}(\d{2})?(\d{2})?$/'],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0', 'lt:1000000'],
            'lines.*.rate' => ['required', 'integer', 'min:0', 'max:100000000000'],
            'lines.*.gst' => ['required', Rule::in(['0', '500', '1800', '4000'])],
        ], [
            'customer_id.*' => 'Choose the customer.', 'dated.*' => 'Enter the date.', 'due_on.*' => 'Pay by must be on or after the date.', 'lines.required' => 'Add what you did and the amount.',
            'lines.*.description.required' => 'Say what it was for.', 'lines.*.sac.regex' => 'A service code has 6 digits.', 'lines.*.quantity.*' => 'Enter how many.', 'lines.*.rate.*' => 'Enter the price.', 'lines.*.gst.*' => 'Choose the GST rate.',
            'inr_rate.*' => 'Enter the rupees for one unit.',
        ]);
        $lines = array_map(fn (array $l): array => [
            'description' => trim($l['description']), 'sac' => $l['sac'] ?? null, 'quantity_thousandths' => (int) round((float) $l['quantity'] * 1000), 'unit' => null, 'rate' => $l['rate'], 'gst_rate_hundredths' => (int) $l['gst'],
        ], array_values($data['lines']));
        $details = ['dated' => $data['dated'], 'due_on' => $data['due_on'] ?? null, 'notes' => $data['notes'] ?? null, 'po_number' => $data['po_number'] ?? null, 'reason' => $data['reason'] ?? null];

        // A note keeps the customer, currency and rate of its invoice.
        if ($isNote) {
            return [$details, $lines];
        }

        $customer = Customer::query()->whereKey($data['customer_id'])->firstOrFail();

        if ($customer->currency !== 'INR' && blank($data['inr_rate'] ?? null)) {
            throw ValidationException::withMessages(['inr_rate' => "Enter the rupees for one {$customer->currency} on the invoice date."]);
        }

        return [[...$details, 'customer_id' => $customer->id, 'currency' => $customer->currency, 'inr_rate_micros' => $customer->currency === 'INR' ? 1_000_000 : (int) round((float) $data['inr_rate'] * 1_000_000)], $lines];
    }
}
