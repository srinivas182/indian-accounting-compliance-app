<?php

declare(strict_types=1);

namespace App\Modules\Companies\Http;

use App\Modules\Companies\Actions\CreateCompany;
use App\Modules\Companies\Models\Company;
use App\Modules\Identity\Models\User;
use App\Support\Company\CompanyContext;
use App\Support\India\Gstin;
use App\Support\India\GstLookup;
use App\Support\India\States;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/** Three short steps. Each one is saved, so the owner can stop and continue on another device. */
final readonly class SetupController
{
    private const SESSION = 'setup';

    public function __construct(private CompanyContext $context) {}

    public function show(Request $request): Response
    {
        return Inertia::render('setup/company', [
            'found' => $request->session()->get(self::SESSION),
            'needsName' => $this->user($request)->name === '',
            'states' => States::options(),
        ]);
    }

    /** Checks the number at once, then looks the company up. */
    public function checkGst(Request $request, GstLookup $lookup): RedirectResponse
    {
        $gstin = $this->gstin($request->string('gstin')->toString());
        $found = $lookup->find($gstin);

        $request->session()->put(self::SESSION, [
            'gstin' => $gstin->value,
            'pan' => $gstin->pan(),
            'state' => States::name($gstin->stateCode()),
            'name' => $found->name ?? '',
            'address' => $found->address ?? '',
            'composition' => $found->composition ?? false,
            'matched' => $found !== null,
        ]);

        return to_route('setup');
    }

    public function clear(Request $request): RedirectResponse
    {
        $request->session()->forget(self::SESSION);

        return to_route('setup');
    }

    public function save(Request $request, CreateCompany $create): RedirectResponse
    {
        $user = $this->user($request);
        $data = $request->validate([
            'your_name' => [Rule::requiredIf($user->name === ''), 'nullable', 'string', 'max:80'],
            'name' => ['required', 'string', 'max:160'],
            'gstin' => ['nullable', 'string'],
            'composition' => ['boolean'],
            'address' => ['nullable', 'string', 'max:500'],
            'state_code' => ['required_without:gstin', 'nullable', Rule::in(array_column(States::options(), 'value'))],
            'pan' => ['nullable', 'string', 'regex:/^[A-Za-z]{5}\d{4}[A-Za-z]$/'],
        ], [
            'your_name.required' => 'Enter your name.',
            'name.required' => 'Enter the company name.',
            'state_code.*' => 'Choose the state.',
            'pan.regex' => 'Check the PAN. It should look like ABCDE1234F.',
        ]);

        $gstin = filled($data['gstin'] ?? null) ? $this->gstin($data['gstin']) : null;

        try {
            $company = $create->handle($user, trim($data['name']), [
                'gstin' => $gstin?->value,
                'gst_kind' => match (true) {
                    $gstin === null => 'none',
                    (bool) ($data['composition'] ?? false) => 'composition',
                    default => 'regular',
                },
                'pan' => $gstin?->pan() ?? (filled($data['pan'] ?? null) ? strtoupper($data['pan']) : null),
                'state_code' => $gstin?->stateCode() ?? $data['state_code'],
                'address' => $data['address'] ?? null,
                'setup_step' => 2,
            ]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['gstin' => 'This GST number is already used by a company here. Ask its owner to invite you.']);
        }

        if ($user->name === '') {
            $user->update(['name' => trim((string) $data['your_name'])]);
        }

        $request->session()->forget(self::SESSION);

        return to_route('setup.sells', $company->id);
    }

    public function showSells(): Response
    {
        return Inertia::render('setup/sells', ['company' => $this->company()->only('id', 'name', 'sells')]);
    }

    public function saveSells(Request $request): RedirectResponse
    {
        $data = $request->validate(['sells' => ['required', Rule::in(['services'])]], ['sells.*' => 'Choose what you sell.']);
        $company = $this->company();
        $company->update(['sells' => $data['sells'], 'setup_step' => null]);

        return to_route('company.home', $company->id);
    }

    private function company(): Company
    {
        return Company::query()->findOrFail($this->context->requireCompanyId());
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }

    /** @throws ValidationException */
    private function gstin(string $typed): Gstin
    {
        try {
            return Gstin::from($typed);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['gstin' => $e->getMessage()]);
        }
    }
}
