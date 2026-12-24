<?php

declare(strict_types=1);

namespace App\Modules\StaffMoney\Http;

use App\Modules\Bank\Matching\Matcher;
use App\Modules\Companies\Enums\Ability;
use App\Modules\Companies\Enums\Role;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\Membership;
use App\Modules\Companies\Support\CurrentMember;
use App\Modules\History\History;
use App\Modules\Identity\Models\User;
use App\Modules\StaffMoney\Actions\PayBack;
use App\Modules\StaffMoney\Balance;
use App\Modules\StaffMoney\Models\Advance;
use App\Modules\StaffMoney\Models\Payback as PaybackRecord;
use App\Modules\StaffMoney\Models\PaybackItem;
use App\Support\Company\CompanyContext;
use App\Support\Money\InWords;
use App\Support\Money\Rupees;
use App\Support\Pdf\Pdf;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as FileResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final readonly class StaffMoneyController
{
    private const HOW = ['upi' => 'UPI', 'bank' => 'Bank transfer', 'cash' => 'Cash', 'salary' => 'With salary'];

    public function __construct(private CurrentMember $member, private CompanyContext $context) {}

    public function index(): Response|RedirectResponse
    {
        if (! $this->member->may(Ability::PayPeople)) {
            return to_route('staff-money.person', [$this->context->requireCompanyId(), $this->member->userId()]);
        }

        // People who left stay in the list while there is money between them and the company.
        $people = Membership::query()->with('user')->where('company_id', $this->context->requireCompanyId())->where('role', '!=', Role::Ca)->get()
            ->map(fn (Membership $m): array => ['id' => $m->user_id, 'name' => $m->user->name, 'role' => $m->role->label(), 'left' => $m->ended_at !== null, 'duePaise' => Balance::of($m->user_id)->duePaise()])
            ->filter(fn (array $p): bool => ! $p['left'] || $p['duePaise'] !== 0)->sortByDesc('duePaise');

        return Inertia::render('staff-money/index', ['people' => array_values($people->all())]);
    }

    public function person(string $company, string $id): Response
    {
        $user = $this->someone($id);
        $balance = Balance::of($user->id);

        return Inertia::render('staff-money/person', [
            'person' => ['id' => $user->id, 'name' => $user->name, 'isYou' => $user->id === $this->member->userId()],
            'canPay' => $this->mayPay($user),
            'owedPaise' => $balance->owedPaise,
            'advanceLeftPaise' => $balance->advanceLeftPaise,
            'duePaise' => $balance->duePaise(),
            'today' => now('Asia/Kolkata')->toDateString(),
            'open' => array_map(fn (array $o): array => [
                'id' => $o['expense']->id, 'payee' => $o['expense']->payee?->name, 'category' => $o['expense']->category?->name,
                'spentOn' => $o['expense']->spent_on?->format('j M Y'), 'leftPaise' => $o['left'],
            ], $balance->open),
            'paybacks' => PaybackRecord::query()->where('user_id', $user->id)->latest('dated')->latest('id')->limit(100)->get()->map(fn (PaybackRecord $p): array => [
                'id' => $p->id, 'number' => $p->number, 'dated' => $p->dated->format('j M Y'), 'paidPaise' => $p->paid_paise, 'fromAdvancePaise' => $p->from_advance_paise,
                'how' => self::HOW[$p->paid_how ?? ''] ?? null, 'reference' => $p->reference, 'cancelled' => $p->cancelled_at !== null,
            ])->all(),
            'advances' => Advance::query()->where('user_id', $user->id)->latest('dated')->latest('id')->limit(100)->get()->map(fn (Advance $a): array => [
                'id' => $a->id, 'dated' => $a->dated->format('j M Y'), 'amountPaise' => $a->amount_paise, 'how' => self::HOW[$a->paid_how] ?? null, 'cancelled' => $a->cancelled_at !== null,
            ])->all(),
        ]);
    }

    public function pay(Request $request, string $company, string $id, PayBack $payBack, Matcher $matcher): RedirectResponse
    {
        $user = $this->payable($id);
        $data = $request->validate([...$this->rules(), 'amount_paise' => ['required', 'integer', 'min:0', 'max:100000000000'], 'paid_how' => ['required_unless:amount_paise,0', 'nullable', 'in:upi,bank,cash,salary']], $this->words());

        try {
            $payback = $payBack->handle($user, $data['amount_paise'], $data['dated'], $data['paid_how'] ?? null, $data['reference'] ?? null);
        } catch (DomainException $e) {
            throw ValidationException::withMessages(['amount_paise' => $e->getMessage()]);
        }

        $matcher->sameAmount($payback->paid_paise);

        return back()->with('done', "Saved. Slip {$payback->number} is ready.")->with('undo', route('staff-money.cancel', [$company, 'payback', $payback->id]));
    }

    public function advance(Request $request, string $company, string $id, History $history, Matcher $matcher): RedirectResponse
    {
        $user = $this->payable($id);
        $data = $request->validate([...$this->rules(), 'amount_paise' => ['required', 'integer', 'min:1', 'max:100000000000'], 'paid_how' => ['required', 'in:upi,bank,cash'], 'returned' => ['required', 'boolean']], $this->words());

        if ($data['returned'] && $data['amount_paise'] > Balance::of($user->id)->advanceLeftPaise) {
            throw ValidationException::withMessages(['amount_paise' => "{$user->name} holds less than this."]);
        }

        $advance = Advance::create([
            'user_id' => $user->id, 'amount_paise' => $data['returned'] ? -$data['amount_paise'] : $data['amount_paise'],
            'dated' => $data['dated'], 'paid_how' => $data['paid_how'], 'reference' => $data['reference'] ?? null, 'recorded_by' => $this->context->userId(),
        ]);
        $history->record($data['returned'] ? 'advance.returned' : 'advance.given', $advance, after: ['name' => $user->name, 'amount_paise' => $data['amount_paise']]);

        $matcher->sameAmount($data['amount_paise']);

        return back()->with('done', 'Saved.')->with('undo', route('staff-money.cancel', [$company, 'advance', $advance->id]));
    }

    public function cancel(string $company, string $kind, string $id, History $history): RedirectResponse
    {
        $record = $kind === 'advance' ? Advance::query()->whereNull('cancelled_at')->findOrFail($id) : PaybackRecord::query()->whereNull('cancelled_at')->findOrFail($id);
        $user = $this->payable($record->user_id);
        $record->update(['cancelled_at' => now()]);
        $history->record("{$kind}.cancelled", $record, after: ['name' => $user->name, 'amount_paise' => $record instanceof Advance ? $record->amount_paise : $record->paid_paise]);

        return back()->with('done', 'Cancelled.');
    }

    public function slip(string $company, string $id, Pdf $pdf): FileResponse
    {
        $payback = PaybackRecord::query()->with('items.expense.payee', 'items.expense.category')->findOrFail($id);
        $user = $this->someone($payback->user_id);

        return $pdf->response($pdf->make('pdf.payback', [
            'company' => Company::query()->findOrFail($company),
            'payback' => $payback,
            'person' => $user->name,
            'how' => self::HOW[$payback->paid_how ?? ''] ?? null,
            'items' => $payback->items->map(fn (PaybackItem $i): array => [
                'date' => $i->expense->spent_on?->format('j M Y'), 'to' => $i->expense->payee?->name, 'for' => $i->expense->category?->name, 'amount' => Rupees::format($i->amount_paise),
            ])->all(),
            'words' => InWords::rupees($payback->paid_paise),
        ]), "Pay-back-{$payback->number}.pdf");
    }

    private function mayPay(User $user): bool
    {
        // Nobody pays themselves, except an owner.
        return $this->member->may(Ability::PayPeople) && ! $this->member->isPreview()
            && ($user->id !== $this->member->userId() || $this->member->get()->role === Role::Owner);
    }

    private function payable(string $id): User
    {
        $user = $this->someone($id);
        abort_unless($this->mayPay($user), 403);

        return $user;
    }

    /** Your own money, or anyone's for the people who pay. */
    private function someone(string $id): User
    {
        abort_unless($id === $this->member->userId() || $this->member->may(Ability::PayPeople), 404);

        return Membership::query()->with('user')->where('company_id', $this->context->requireCompanyId())->where('user_id', $id)->firstOrFail()->user;
    }

    /** @return array<string, list<string>> */
    private function rules(): array
    {
        return ['dated' => ['required', 'date_format:Y-m-d', 'after:2015-01-01', 'before_or_equal:'.now('Asia/Kolkata')->toDateString()], 'reference' => ['nullable', 'string', 'max:60']];
    }

    /** @return array<string, string> */
    private function words(): array
    {
        return ['amount_paise.*' => 'Enter the amount.', 'dated.before_or_equal' => 'The date cannot be in the future.', 'dated.*' => 'Enter the date.', 'paid_how.*' => 'Choose how it was paid.'];
    }
}
