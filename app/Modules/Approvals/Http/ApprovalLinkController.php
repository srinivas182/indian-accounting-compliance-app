<?php

declare(strict_types=1);

namespace App\Modules\Approvals\Http;

use App\Modules\Approvals\Actions\AskForApproval;
use App\Modules\Approvals\Actions\Decide;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\Membership;
use App\Modules\Expenses\Support\ExpenseView;
use App\Support\Company\CompanyContext;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** The page behind the button in an approval message. Opening it changes nothing. */
final readonly class ApprovalLinkController
{
    public function __construct(private CompanyContext $context, private AskForApproval $links) {}

    public function show(string $companyId, string $token, ExpenseView $view): Response
    {
        abort_unless(Str::isUuid($companyId), 404);

        return $this->context->run($companyId, function () use ($companyId, $token, $view): Response {
            $open = $this->links->open($token);

            if ($open === null) {
                return Inertia::render('approvals/ended', ['companyId' => $companyId, 'done' => session('done')]);
            }

            [$link, $expense] = $open;

            return Inertia::render('approvals/link', [
                'company' => Company::query()->findOrFail($companyId)->name,
                'person' => $link->user->name,
                'expense' => $view->full($expense),
            ]);
        });
    }

    public function decide(Request $request, string $companyId, string $token, Decide $decide): RedirectResponse
    {
        abort_unless(Str::isUuid($companyId), 404);
        $data = $request->validate([
            'answer' => ['required', 'in:yes,no,ask'],
            'note' => ['required_unless:answer,yes', 'nullable', 'string', 'max:300'],
        ], ['note.required_unless' => 'Write a few words, so the person knows why.']);

        return $this->context->run($companyId, function () use ($companyId, $token, $data, $decide): RedirectResponse {
            $open = $this->links->open($token);
            $words = 'This was decided already.';

            if ($open !== null) {
                [$link, $expense] = $open;
                $person = Membership::query()->with('user')->where('company_id', $companyId)->where('user_id', $link->user_id)->whereNull('ended_at')->firstOrFail();

                try {
                    if ($data['answer'] === 'ask') {
                        $decide->ask($expense->id, $person, (string) $data['note']);
                        $link->update(['used_at' => now()]);
                        $words = 'Your question is sent.';
                    } else {
                        $decide->handle($expense->id, $person, $data['answer'] === 'yes', $data['note'] ?? null);
                        $words = $data['answer'] === 'yes' ? 'Approved. The person is told.' : 'Not approved. The person is told why.';
                    }
                } catch (DomainException) {
                    // Someone else decided in the same moment. The page says so.
                }
            }

            return to_route('approval.link', ['companyId' => $companyId, 'token' => $token])->with('done', $words);
        });
    }
}
