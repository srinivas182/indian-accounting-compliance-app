<?php

declare(strict_types=1);

namespace App\Modules\Review\Http;

use App\Modules\Companies\Enums\Role;
use App\Modules\Companies\Models\Membership;
use App\Modules\Companies\Support\CurrentMember;
use App\Modules\Questions\AskQuestion;
use App\Modules\Review\FinancialIq;
use App\Modules\Review\Models\Dismissed;
use App\Modules\Review\SpendingHealth;
use App\Modules\Review\Suggestions;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final readonly class ReviewController
{
    public function __construct(private CurrentMember $member, private Suggestions $suggestions) {}

    public function show(Request $request, FinancialIq $iq, SpendingHealth $health): Response
    {
        $month = $this->month($request);
        $before = $iq->for($month->subMonth());

        return Inertia::render('review/index', [
            'month' => $month->format('Y-m'), 'name' => $month->format('F Y'), 'before' => $month->subMonth()->format('Y-m'), 'after' => $month->addMonth()->endOfMonth()->isPast() ? $month->addMonth()->format('Y-m') : null,
            'iq' => $iq->for($month), 'scoreBefore' => $before['score'], 'spending' => $health->for($month), 'suggestions' => $this->suggestions->for($month),
            'hasCa' => $this->ca() !== null && $this->member->get()->role !== Role::Ca,
        ]);
    }

    public function dismiss(Request $request, string $company): RedirectResponse
    {
        $what = $request->validate(['what' => ['required', 'string', 'max:160']])['what'];
        Dismissed::query()->firstOrCreate(['what' => $what], ['by' => $this->member->userId()]);

        return back()->with('done', 'We do not show it again.')->with('undo', route('review.bring-back', [$company, 'what' => $what]));
    }

    public function bringBack(Request $request): RedirectResponse
    {
        Dismissed::query()->where('what', $request->string('what')->toString())->delete();

        return back()->with('done', 'It is back.');
    }

    /** The words come from our own rules, not from the browser. */
    public function askCa(Request $request, AskQuestion $ask): RedirectResponse
    {
        $suggestion = collect($this->suggestions->for($this->month($request)))->firstWhere('id', $request->string('what')->toString());
        $ca = $this->ca();
        abort_if($suggestion === null || $suggestion['askCa'] === null, 404);

        if ($ca === null) {
            throw ValidationException::withMessages(['what' => 'Invite your CA first, under People.']);
        }

        $ask->ask($this->member->get()->load('user'), $suggestion['askCa'], null, $ca->user_id);
        Dismissed::query()->firstOrCreate(['what' => $suggestion['id']], ['by' => $this->member->userId()]);

        return back()->with('done', "Sent to {$ca->user->name}. The answer comes under Questions.");
    }

    private function ca(): ?Membership
    {
        return Membership::query()->with('user')->where('company_id', $this->member->get()->company_id)->where('role', Role::Ca)->whereNull('ended_at')->oldest()->first();
    }

    /** The last month that is over. */
    private function month(Request $request): CarbonImmutable
    {
        $last = CarbonImmutable::parse(now('Asia/Kolkata')->format('Y-m-01'))->subMonth();
        $typed = $request->string('month')->toString();

        return preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', $typed) === 1 && ($month = CarbonImmutable::parse("{$typed}-01"))->lte($last) ? $month : $last;
    }
}
