<?php

declare(strict_types=1);

namespace App\Modules\Invoices\Jobs;

use App\Modules\Approvals\Approvers;
use App\Modules\Invoices\Models\Invoice;
use App\Modules\Settings\Settings;
use App\Support\Company\CompanyContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Once a day for one company. Only when the owner switched it on: on the due day, then after 3, 7 and 15 days. */
final class RemindCustomers implements ShouldQueue
{
    use Queueable;

    private const DAYS = [0, 3, 7, 15];

    public function __construct(public readonly string $companyId) {}

    public function handle(CompanyContext $context, Settings $settings, Approvers $people): void
    {
        $context->run($this->companyId, function () use ($settings, $people): void {
            if (! $settings->on('invoice_reminders')) {
                return;
            }

            $today = now('Asia/Kolkata')->toDateString();
            $days = array_map(fn (int $late): string => now('Asia/Kolkata')->subDays($late)->toDateString(), self::DAYS);
            $answerTo = $people->owners()->first()?->user->email;

            Invoice::query()->final()->where('kind', 'invoice')->whereNotNull('sent_at')->whereIn('due_on', $days)->get()
                ->filter(fn (Invoice $i): bool => $i->last_reminded_at?->timezone('Asia/Kolkata')->toDateString() !== $today && $i->leftToPay() > 0)
                ->each(fn (Invoice $i) => EmailInvoice::dispatch($this->companyId, $i->id, $answerTo, true));
        });
    }
}
