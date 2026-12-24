<?php

declare(strict_types=1);

namespace App\Modules\Review;

use App\Modules\Companies\Enums\Ability;
use App\Modules\Companies\Enums\Role;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\Membership;
use App\Modules\Companies\Support\CurrentMember;
use App\Modules\Dashboard\Books;
use App\Support\Company\CompanyContext;
use App\Support\Messages\Message;
use App\Support\Messages\Messenger;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** On the 5th, for the owners. Nothing is sent when there is too little to say. */
final class SendMonthlyReview implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $companyId) {}

    public function handle(CompanyContext $context, CurrentMember $member, FinancialIq $iq, Suggestions $suggestions, Messenger $messenger, Books $books): void
    {
        $context->run($this->companyId, function () use ($books, $member, $iq, $suggestions, $messenger): void {
            $books->forget();
            $month = CarbonImmutable::parse(now('Asia/Kolkata')->format('Y-m-01'))->subMonth();
            $company = Company::query()->findOrFail($this->companyId)->name;

            foreach (Membership::query()->with('user')->where('company_id', $this->companyId)->where('role', Role::Owner)->whereNull('ended_at')->get()->filter(fn (Membership $m): bool => $m->may(Ability::SeeProfit)) as $owner) {
                $member->set($owner);
                $score = $iq->for($month)['score'];

                if ($score === null) {
                    continue;
                }

                $before = $iq->for($month->subMonth())['score'];
                $change = $before === null || $before === $score ? '' : ', '.($score > $before ? 'up from ' : 'down from ').$before;
                $first = $suggestions->for($month)[0] ?? null;
                $messenger->toPerson($owner->user, new Message(
                    template: 'update', title: "{$company}: your {$month->format('F')} review is ready", lines: ["Financial IQ {$score} of 100{$change}.", ...($first === null ? [] : ["First idea: {$first['title']}."])],
                    button: 'See the review', url: url("/c/{$this->companyId}/profit/review"),
                ));
            }

            $member->clear();
        });
    }
}
