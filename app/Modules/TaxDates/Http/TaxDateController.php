<?php

declare(strict_types=1);

namespace App\Modules\TaxDates\Http;

use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Support\CurrentMember;
use App\Modules\History\History;
use App\Modules\TaxDates\Models\TaxDone;
use App\Modules\TaxDates\TaxDates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final readonly class TaxDateController
{
    public function __construct(private TaxDates $dates, private CurrentMember $member, private History $history) {}

    public function index(): Response
    {
        return Inertia::render('tax-dates/index', ['dates' => $this->dates->around(), 'hasGst' => Company::query()->findOrFail($this->member->get()->company_id)->gstin !== null]);
    }

    public function done(Request $request, string $company): RedirectResponse
    {
        $what = $this->known($request);
        TaxDone::query()->firstOrCreate(['what' => $what['id']], ['done_by' => $this->member->userId()]);
        $this->history->record('tax.done', $this->member->get(), after: ['name' => "{$what['title']}, ".lcfirst($what['about'])]);

        return back()->with('done', 'Marked as done.')->with('undo', route('tax-dates.undo', [$company, 'what' => $what['id']]));
    }

    public function undo(Request $request): RedirectResponse
    {
        $what = $this->known($request);
        TaxDone::query()->where('what', $what['id'])->delete();
        $this->history->record('tax.undone', $this->member->get(), after: ['name' => "{$what['title']}, ".lcfirst($what['about'])]);

        return back()->with('done', 'It is open again.');
    }

    /** @return array{id: string, title: string, about: string, due: string, days: int, done: bool} */
    private function known(Request $request): array
    {
        return collect($this->dates->around())->firstWhere('id', $request->string('what')->toString()) ?? abort(404);
    }
}
