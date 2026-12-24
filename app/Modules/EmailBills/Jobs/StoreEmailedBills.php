<?php

declare(strict_types=1);

namespace App\Modules\EmailBills\Jobs;

use App\Modules\Companies\Enums\Ability;
use App\Modules\Companies\Enums\Role;
use App\Modules\Companies\Models\Membership;
use App\Modules\Documents\Actions\StoreDocument;
use App\Modules\Expenses\Actions\AddBill;
use App\Support\Company\CompanyContext;
use App\Support\Messages\Message;
use App\Support\Messages\Messenger;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use RuntimeException;

/** Files become drafts. Nothing from an email counts until a person checks it. */
final class StoreEmailedBills implements ShouldQueue
{
    use Queueable;

    public int $tries = 1; // A second run could add the same bill twice. Downloads are tried again inside.

    public int $timeout = 300;

    /** @param list<array{token: string, name: string}> $files */
    public function __construct(public readonly string $companyId, public readonly string $from, public readonly array $files) {}

    public function handle(CompanyContext $context, StoreDocument $store, AddBill $add, Messenger $messenger): void
    {
        $context->run($this->companyId, function () use ($store, $add, $messenger): void {
            $people = Membership::query()->with('user')->where('company_id', $this->companyId)->whereNull('ended_at')->orderBy('created_at')->get();
            $sender = $this->from === '' ? null : $people->first(fn (Membership $m): bool => $m->user->email === $this->from && $m->may(Ability::AddExpenses));
            // A shop that writes directly is not a member. Its bills go to the owner.
            $for = $sender ?? $people->firstWhere('role', Role::Owner);
            $count = 0;

            foreach ($this->files as $file) {
                if ($for === null || ! RateLimiter::attempt("emailed-bills:{$this->companyId}", 200, fn () => true, 86_400)) {
                    break;
                }

                $answer = Http::withHeader('api-key', (string) config('services.brevo.key'))->timeout(60)->retry(3, 2000, throw: false)
                    ->get('https://api.brevo.com/v3/inbound/attachments/'.rawurlencode($file['token']));
                $bytes = $answer->body();

                if (! $answer->successful() || strlen($bytes) > config('documents.max_kilobytes') * 1024) {
                    continue;
                }

                try {
                    $add->handle($store->bytes($bytes, $file['name']), $for->user_id, 'email');
                    $count++;
                } catch (RuntimeException) {
                    // A logo or a calendar file. Not a bill.
                }
            }

            if ($count === 0 && $sender !== null) {
                $messenger->toPerson($sender->user, new Message(
                    template: 'update',
                    title: 'We found no bill in your email',
                    lines: ['Attach the bill as a PDF or a photo, then send it again.'],
                ));
            }
        });
    }
}
