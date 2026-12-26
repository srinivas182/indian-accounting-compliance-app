<?php

declare(strict_types=1);

namespace App\Modules\DailyNote;

use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\Membership;
use App\Modules\Settings\Settings;
use App\Support\Company\CompanyContext;
use App\Support\Messages\Message;
use App\Support\Messages\Messenger;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

/** One message a day for each person, and none when nothing waits. */
final class SendDailyNote implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $companyId) {}

    public function handle(CompanyContext $context, Settings $settings, WorkList $work, Messenger $messenger): void
    {
        $context->run($this->companyId, function () use ($settings, $work, $messenger): void {
            if (! $settings->on('daily_note')) {
                return;
            }

            $company = Company::query()->findOrFail($this->companyId)->name;

            foreach (Membership::query()->with('user')->where('company_id', $this->companyId)->whereNull('ended_at')->get() as $person) {
                $list = $work->for($person);

                if ($list === [] || ! Cache::add("daily-note:{$person->id}:".now('Asia/Kolkata')->toDateString(), true, now()->addDays(2))) {
                    continue;
                }

                $messenger->toPerson($person->user, new Message(
                    template: 'update', title: "Today at {$company}", lines: array_map(fn (array $w): string => $w['text'].'.', array_slice($list, 0, 6)), button: 'Start',
                    url: url("/c/{$this->companyId}".(count($list) === 1 ? $list[0]['path'] : '')),
                ), inApp: false);
            }
        });
    }
}
