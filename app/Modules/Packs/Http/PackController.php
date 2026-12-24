<?php

declare(strict_types=1);

namespace App\Modules\Packs\Http;

use App\Modules\Bank\Models\BankLine;
use App\Modules\Companies\Enums\Ability;
use App\Modules\Companies\Support\CurrentMember;
use App\Modules\Documents\Models\Document;
use App\Modules\Expenses\Models\Expense;
use App\Modules\History\History;
use App\Modules\Invoices\Models\Invoice;
use App\Modules\Months\Models\ClosedMonth;
use App\Modules\Packs\Jobs\MakePack;
use App\Modules\Packs\Models\Pack;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final readonly class PackController
{
    public function __construct(private CurrentMember $member) {}

    public function index(): Response
    {
        $this_ = CarbonImmutable::parse(now('Asia/Kolkata')->format('Y-m-01'));
        $closed = ClosedMonth::query()->whereNull('opened_at')->get()->keyBy(fn (ClosedMonth $c): string => $c->month->format('Y-m'));

        return Inertia::render('packs/index', [
            'months' => array_map(function (int $back) use ($this_, $closed): array {
                $month = $this_->subMonths($back);

                return ['value' => $month->format('Y-m'), 'label' => $month->format('F Y'), 'closed' => $closed->has($month->format('Y-m'))];
            }, range(1, 12)),
            'mayTakeAll' => $this->member->may(Ability::ManageCompany),
            'packs' => $this->mine()->with('maker')->latest()->limit(50)->get()->map(fn (Pack $p): array => ['id' => $p->id, 'title' => $p->title(), 'state' => $p->state, 'by' => $p->maker->name, 'on' => $p->created_at->timezone('Asia/Kolkata')->format('j M Y, g:i a'), 'size' => $p->bytes === null ? null : self::size($p->bytes), 'files' => $p->files, 'complete' => $p->is_complete || $p->is_everything])->all(),
        ]);
    }

    public function store(Request $request, History $history): RedirectResponse
    {
        $data = $request->validate(['month' => ['required_without:all', 'nullable', 'date_format:Y-m'], 'all' => ['boolean']], ['month.*' => 'Choose the month.']);
        $all = (bool) ($data['all'] ?? false);
        abort_if($all && ! $this->member->may(Ability::ManageCompany), 403);

        if (! RateLimiter::attempt("packs:{$this->member->get()->company_id}", 20, fn () => true, 3600)) {
            throw ValidationException::withMessages(['month' => 'That is many packs in one hour. Wait a little.']);
        }

        $from = $all ? $this->firstDay() : CarbonImmutable::parse("{$data['month']}-01");
        $pack = Pack::create([
            'made_by' => $this->member->userId(), 'from_day' => $from->toDateString(), 'to_day' => ($all ? now('Asia/Kolkata') : $from->endOfMonth())->toDateString(), 'is_everything' => $all, 'has_salaries' => $this->member->may(Ability::SeeSalaries),
            'is_complete' => ! $all && ClosedMonth::query()->whereNull('opened_at')->whereDate('month', $from)->exists(),
        ]);
        $history->record('pack.made', $pack, after: ['name' => $pack->title()]);
        MakePack::dispatch($pack->company_id, $pack->id)->afterCommit();

        return to_route('packs', $pack->company_id)->with('done', 'We are making it. You also get a message when it is ready.');
    }

    public function download(string $company, string $id, History $history): StreamedResponse
    {
        $pack = $this->mine()->where('state', 'ready')->findOrFail($id);
        $history->record('pack.downloaded', $pack, after: ['name' => $pack->title()]);

        return Storage::disk(Document::disk())->download((string) $pack->path, $pack->fileName());
    }

    /**
     * A pack with salaries is only for people who may see them, and all data only for owners.
     *
     * @return Builder<Pack>
     */
    private function mine(): Builder
    {
        return Pack::query()->when(! $this->member->may(Ability::SeeSalaries), fn (Builder $q) => $q->where('has_salaries', false))->when(! $this->member->may(Ability::ManageCompany), fn (Builder $q) => $q->where('is_everything', false));
    }

    private function firstDay(): CarbonImmutable
    {
        $days = array_filter([Expense::query()->min('spent_on'), Invoice::query()->min('dated'), BankLine::query()->min('dated'), now('Asia/Kolkata')->toDateString()], is_string(...));

        return CarbonImmutable::parse(min($days));
    }

    private static function size(int $bytes): string
    {
        return $bytes < 1_000_000 ? max(1, intdiv($bytes, 1000)).' KB' : number_format($bytes / 1_000_000, 1).' MB';
    }
}
