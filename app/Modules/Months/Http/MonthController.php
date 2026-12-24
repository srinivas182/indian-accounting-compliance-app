<?php

declare(strict_types=1);

namespace App\Modules\Months\Http;

use App\Modules\Companies\Enums\Role;
use App\Modules\Companies\Models\Membership;
use App\Modules\Companies\Support\CurrentMember;
use App\Modules\History\History;
use App\Modules\Months\Models\ClosedMonth;
use App\Modules\Months\MonthCheck;
use App\Support\Company\CompanyContext;
use App\Support\Messages\Message;
use App\Support\Messages\Messenger;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final readonly class MonthController
{
    public function __construct(private CompanyContext $context, private CurrentMember $member, private MonthCheck $check, private History $history, private Messenger $messenger) {}

    public function show(Request $request): Response
    {
        $month = $this->month($request);
        $closed = ClosedMonth::query()->with('closer')->whereNull('opened_at')->whereDate('month', $month)->first();
        $next = $month->addMonth();
        $isRunning = $month->isSameMonth(now('Asia/Kolkata'));

        return Inertia::render('months/close', [
            'month' => $month->format('Y-m'), 'name' => $month->format('F Y'), 'before' => $month->subMonth()->format('Y-m'), 'after' => $next->isFuture() ? null : $next->format('Y-m'),
            'isRunning' => $isRunning, 'checks' => $this->check->for($month),
            'closed' => $closed === null ? null : ['by' => $closed->closer->name, 'on' => $closed->created_at->timezone('Asia/Kolkata')->format('j M Y'), 'note' => $closed->note, 'missing' => $closed->missing],
        ]);
    }

    public function close(Request $request): RedirectResponse
    {
        $month = $this->month($request);
        $request->validate(['note' => ['nullable', 'string', 'max:500']]);

        if (! $month->endOfMonth()->lt(CarbonImmutable::now('Asia/Kolkata')->startOfDay())) {
            throw ValidationException::withMessages(['note' => 'This month is not over yet.']);
        }

        $missing = array_values(array_map(fn (array $c): string => "{$c['title']}: {$c['note']}", array_filter($this->check->for($month), fn (array $c): bool => $c['count'] > 0)));

        if ($missing !== [] && blank($request->input('note'))) {
            throw ValidationException::withMessages(['note' => 'Say why it is closed with something missing.']);
        }

        DB::transaction(function () use ($month, $missing, $request): void {
            if (ClosedMonth::query()->whereNull('opened_at')->whereDate('month', $month)->exists()) {
                return;
            }

            $closed = ClosedMonth::create(['month' => $month->toDateString(), 'closed_by' => $this->member->userId(), 'note' => $request->input('note'), 'missing' => $missing]);
            $this->history->record('month.closed', $closed, after: ['name' => $month->format('F Y'), 'note' => $closed->note]);
            $this->tell($month, 'is closed', 'Nobody can change it now.');
        });

        return back()->with('done', "{$month->format('F Y')} is closed.");
    }

    public function open(Request $request): RedirectResponse
    {
        $month = $this->month($request);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']], ['reason.required' => 'Say why it is opened again.']);
        $closed = ClosedMonth::query()->whereNull('opened_at')->whereDate('month', $month)->firstOrFail();
        $closed->update(['opened_at' => now(), 'opened_by' => $this->member->userId(), 'open_reason' => $data['reason']]);
        $this->history->record('month.opened', $closed, after: ['name' => $month->format('F Y'), 'note' => $data['reason']]);
        $this->tell($month, 'is open again', "Reason: {$data['reason']}");

        return back()->with('done', "{$month->format('F Y')} is open again.");
    }

    /** The accountant or owner has done their part. */
    public function ready(Request $request): RedirectResponse
    {
        $month = $this->month($request);
        $left = array_sum(array_column($this->check->for($month), 'count'));
        $this->tell($month, 'is ready for you', $left === 0 ? 'Nothing is missing.' : "{$left} ".($left === 1 ? 'thing is' : 'things are').' still missing.', onlyCa: true)
            || throw ValidationException::withMessages(['note' => 'There is no CA yet. Invite your CA under People.']);
        $this->history->record('month.ready', $this->member->get(), after: ['name' => $month->format('F Y')]);

        return back()->with('done', 'Your CA is told.');
    }

    /** Tells the owners and the CA, except the person who did it. */
    private function tell(CarbonImmutable $month, string $what, string $more, bool $onlyCa = false): bool
    {
        $people = Membership::query()->with('user')->where('company_id', $this->context->requireCompanyId())->whereNull('ended_at')->whereIn('role', $onlyCa ? [Role::Ca] : [Role::Ca, Role::Owner])->where('user_id', '!=', $this->member->userId())->get();
        $company = $this->member->get()->company()->sole()->name;

        foreach ($people as $person) {
            $this->messenger->toPerson($person->user, new Message(template: 'update', title: "{$company}: {$month->format('F Y')} {$what}", lines: [$more], button: 'Open it', url: url("/c/{$this->context->requireCompanyId()}/close?month={$month->format('Y-m')}")));
        }

        return $people->isNotEmpty();
    }

    /** The month before is the usual one to close. */
    private function month(Request $request): CarbonImmutable
    {
        $typed = $request->string('month')->toString();

        return preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', $typed) === 1 ? CarbonImmutable::parse("{$typed}-01") : CarbonImmutable::parse(now('Asia/Kolkata')->format('Y-m-01'))->subMonth();
    }
}
