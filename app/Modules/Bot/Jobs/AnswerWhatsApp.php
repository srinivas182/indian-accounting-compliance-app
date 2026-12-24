<?php

declare(strict_types=1);

namespace App\Modules\Bot\Jobs;

use App\Modules\Bot\Bot;
use App\Modules\Bot\Incoming;
use App\Modules\Bot\Reply;
use App\Modules\Bot\Talk;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\Membership;
use App\Modules\Companies\Support\CurrentMember;
use App\Modules\Identity\Models\User;
use App\Support\Company\CompanyContext;
use App\Support\WhatsApp\WhatsApp;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Throwable;

/** Finds the person by the number, then the company, then lets the bot answer. */
final class AnswerWhatsApp implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 1; // A second run could add the same expense twice.

    public int $timeout = 240;

    public function __construct(
        public readonly string $messageId, public readonly string $from, public readonly string $type,
        public readonly string $text = '', public readonly ?string $choice = null, public readonly ?string $mediaId = null, public readonly string $fileName = 'photo.jpg',
    ) {}

    public function handle(WhatsApp $whatsApp, CompanyContext $context, CurrentMember $member): void
    {
        if (! RateLimiter::attempt("whatsapp:{$this->from}", 60, fn () => true, 60)) {
            return;
        }

        $whatsApp->seen($this->messageId);
        $user = User::query()->where('mobile', $this->from)->first();

        if ($user === null) {
            // Once a day, and the same words for everybody. Nothing about any company.
            Cache::add("whatsapp-unknown:{$this->from}", true, now()->addDay()) && $whatsApp->reply($this->from, self::unknown());

            return;
        }

        // Messages of one person are answered one after the other.
        $reply = Cache::lock("whatsapp-person:{$user->id}", 230)->block(200, fn (): Reply => $this->ask($user, $whatsApp, $context, $member));
        $whatsApp->reply($this->from, $reply);
    }

    private function ask(User $user, WhatsApp $whatsApp, CompanyContext $context, CurrentMember $member): Reply
    {
        $context->actAs($user->id);

        try {
            $companies = Company::query()->orderBy('name')->get(['id', 'name']);
            [$chosen, $choice] = str_contains((string) $this->choice, '|') ? explode('|', (string) $this->choice, 2) : [null, $this->choice];
            $kept = Cache::get("whatsapp-company:{$user->id}");
            $switch = preg_match('/^(change|switch)( company)?[.! ]*$/i', trim($this->text)) === 1;
            $company = $companies->firstWhere('id', $chosen ?? $kept) ?? ($companies->count() === 1 ? $companies->first() : null);

            if ($companies->isEmpty()) {
                return self::unknown();
            }

            if ($company === null || ($switch && $companies->count() > 1)) {
                // The last one first
                return new Reply('Which company is this for?', array_values($companies->sortBy(fn (Company $c): int => $c->id === $kept ? 0 : 1)->take(10)->map(fn (Company $c): array => ['id' => "{$c->id}|open:", 'title' => $c->name])->all()));
            }

            Cache::put("whatsapp-company:{$user->id}", $company->id, now()->addDays(90));

            if ($choice === 'open:') {
                return new Reply("Now {$company->name}. Send your bill or question again.\n\nType “change company” for another one.");
            }

            return $context->run($company->id, function () use ($user, $company, $member, $whatsApp, $choice, $companies): Reply {
                $membership = Membership::query()->with('user')->where('company_id', $company->id)->where('user_id', $user->id)->whereNull('ended_at')->first();

                if ($membership === null) {
                    return self::unknown();
                }

                $member->set($membership);
                $reply = $this->answer($company, $choice, $whatsApp);

                // With several companies, every answer says which one it is about.
                return new Reply(($companies->count() > 1 ? "{$company->name}\n\n" : '').$reply->text, array_map(fn (array $c): array => ['id' => "{$company->id}|{$c['id']}", 'title' => $c['title']], $reply->choices), $reply->url, $reply->urlLabel);
            });
        } catch (Throwable $e) {
            report($e);

            return new Reply('Something went wrong on our side. Look on the website if it was saved. If not, please send it again.');
        } finally {
            $member->clear();
            $context->actAs(null);
        }
    }

    private function answer(Company $company, ?string $choice, WhatsApp $whatsApp): Reply
    {
        $file = null;

        if ($this->mediaId !== null) {
            $file = $whatsApp->file($this->mediaId);

            if ($file === null) {
                return new Reply('The file did not arrive, or it is larger than 15 MB. Please send it again.');
            }
        } elseif (! in_array($this->type, ['text', 'interactive', 'button'], true)) {
            return new Reply('I can read words, photos and PDFs. Voice notes come later.');
        }

        return app(Bot::class)->answer(new Incoming($this->text, $choice, $file, $this->fileName), new Talk("talk:whatsapp:{$company->id}:{$this->from}", 'whatsapp'));
    }

    private static function unknown(): Reply
    {
        return new Reply('This number is not connected to a company here yet. Ask the owner of your company to invite this number, or start with your own company.', url: (string) config('app.url'), urlLabel: Str::limit((string) config('app.name'), 40));
    }
}
