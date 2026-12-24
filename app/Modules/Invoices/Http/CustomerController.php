<?php

declare(strict_types=1);

namespace App\Modules\Invoices\Http;

use App\Modules\History\History;
use App\Modules\Identity\Support\Contact;
use App\Modules\Invoices\Models\Customer;
use App\Support\Company\CompanyContext;
use App\Support\India\Countries;
use App\Support\India\Gstin;
use App\Support\India\States;
use App\Support\Money\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

final readonly class CustomerController
{
    public function __construct(private CompanyContext $context, private History $history) {}

    public function index(): Response
    {
        return Inertia::render('invoices/customers', [
            'customers' => Customer::query()->orderBy('name')->get()->map(fn (Customer $c): array => [
                'id' => $c->id, 'name' => $c->name, 'email' => $c->email ?? '', 'mobile' => $c->mobile ?? '', 'gstin' => $c->gstin ?? '', 'country' => $c->country,
                'stateCode' => $c->state_code ?? '', 'address' => $c->address ?? '', 'isSez' => $c->is_sez, 'currency' => $c->currency, 'place' => States::name($c->state_code) ?? Countries::name($c->country),
            ])->all(),
            'states' => States::options(),
            'countries' => Countries::options(),
            'currencies' => array_keys(Money::SIGNS),
        ]);
    }

    public function store(Request $request, string $company): RedirectResponse
    {
        $customer = Customer::create($this->details($request, null));
        $this->history->record('customer.added', $customer, after: ['name' => $customer->name]);

        return $request->boolean('for_invoice') ? to_route('invoices.new', [$company, 'customer' => $customer->id])->with('done', "{$customer->name} added.") : back()->with('done', "{$customer->name} added.");
    }

    public function update(Request $request, string $company, string $id): RedirectResponse
    {
        $customer = Customer::query()->findOrFail($id);
        $before = $customer->only($customer->getFillable());
        $customer->update($this->details($request, $id));
        $after = $customer->only($customer->getFillable());

        if ($before !== $after) {
            $this->history->record('customer.changed', $customer, $before, $after);
        }

        return back()->with('done', 'Saved. Old invoices stay as they were.');
    }

    /** @return array<string, mixed> */
    private function details(Request $request, ?string $id): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160', Rule::unique(Customer::class, 'name')->where('company_id', $this->context->requireCompanyId())->ignore($id)],
            'country' => ['required', Rule::in(Countries::codes())],
            'gstin' => ['nullable', 'string'],
            'state_code' => ['nullable', Rule::in(array_column(States::options(), 'value'))],
            'address' => ['nullable', 'string', 'max:500'],
            'email' => ['nullable', 'email', 'max:255'],
            'mobile' => ['nullable', 'string', 'max:30'],
            'is_sez' => ['boolean'],
            'currency' => ['required', Rule::in(array_keys(Money::SIGNS))],
        ], ['name.required' => 'Enter the name.', 'name.unique' => 'You already have a customer with this name.', 'email.email' => 'Check the email address.']);
        $isIndian = $data['country'] === 'IN';
        $gstin = null;

        try {
            $gstin = $isIndian && filled($data['gstin'] ?? null) ? Gstin::from((string) $data['gstin']) : null;
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['gstin' => $e->getMessage()]);
        }

        try {
            $mobile = filled($data['mobile'] ?? null) ? Contact::mobile((string) $data['mobile'])->value : null;
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['mobile' => $e->getMessage()]);
        }

        $state = $gstin?->stateCode() ?? ($data['state_code'] ?? null);

        if ($isIndian && $state === null) {
            throw ValidationException::withMessages(['state_code' => 'Choose the state. It decides the GST.']);
        }

        return [
            'name' => trim($data['name']), 'country' => $data['country'], 'gstin' => $gstin?->value, 'state_code' => $isIndian ? $state : null, 'address' => $data['address'] ?? null,
            'email' => filled($data['email'] ?? null) ? mb_strtolower((string) $data['email']) : null, 'mobile' => $mobile, 'is_sez' => $isIndian && ($data['is_sez'] ?? false), 'currency' => $data['currency'],
        ];
    }
}
