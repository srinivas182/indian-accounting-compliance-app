<?php

declare(strict_types=1);

namespace App\Modules\Notices;

use App\Modules\Approvals\Models\Comment;
use App\Modules\Expenses\Enums\ExpenseStatus;
use App\Modules\Expenses\Models\Expense;
use App\Modules\Identity\Models\User;
use App\Modules\Questions\Models\Question;
use App\Support\Company\CompanyContext;
use App\Support\Messages\Message;
use Illuminate\Support\Str;

/** Keeps what a person is told, and shows only what still matters. */
final readonly class Notices
{
    private const DAYS = 14;

    private const BUTTONS = ['yes' => 'Approve', 'reject' => 'Reject', 'question' => 'Ask', 'answer' => 'Answer', 'reply' => 'Answer'];

    public function __construct(private CompanyContext $context) {}

    public function keep(User $person, Message $message): void
    {
        // An invite or a sign-in message has no company yet.
        if ($this->context->companyId() === null) {
            return;
        }

        $choices = [];

        foreach ($message->payloads as $payload) {
            $id = Str::after($payload, '|');
            $title = self::BUTTONS[Str::before($id, ':')] ?? null;
            $title === null ? null : $choices[] = ['id' => $id, 'title' => $title];
        }

        $isApproval = str_starts_with($choices[0]['id'] ?? '', 'yes:');
        $title = Str::limit($message->title, 250, '');

        // A reminder takes the place of the first message, so nobody sees the same thing twice.
        Notice::query()->where('user_id', $person->id)->whereNull('hidden_at')
            ->when($choices === [], fn ($q) => $q->where('title', $title)->where('url', $message->url), fn ($q) => $q->whereJsonContains('choices', [['id' => $choices[0]['id']]]))
            ->delete();
        Notice::create([
            'user_id' => $person->id, 'title' => $title, 'choices' => $choices,
            // The last line of an approval explains the page behind the link. Here the buttons are right below.
            'lines' => $isApproval ? array_slice($message->lines, 0, -1) : $message->lines,
            'url' => $isApproval ? url("/c/{$this->context->requireCompanyId()}/approvals") : $message->url,
            'url_label' => $message->button,
        ]);
    }

    /** @return list<array<string, mixed>> the newest first */
    public function for(string $userId): array
    {
        $open = Notice::query()->where('user_id', $userId)->whereNull('hidden_at')->where('created_at', '>', now()->subDays(self::DAYS))->latest()->latest('id')->limit(30)->get();

        if ($open->isEmpty()) {
            return [];
        }

        $about = fn (string ...$kinds): array => array_values(array_unique($open->map(fn (Notice $n): array => explode(':', $n->choices[0]['id'] ?? '::'))->filter(fn (array $c): bool => in_array($c[0], $kinds, true))->pluck(1)->all()));
        $waiting = ($ids = $about('yes')) === [] ? [] : Expense::query()->whereIn('id', $ids)->where('status', ExpenseStatus::Waiting)->whereNull('cancelled_at')->pluck('id')->flip()->all();
        $questions = ($ids = $about('reply')) === [] ? [] : Question::query()->whereIn('id', $ids)->waitingFor($userId)->pluck('id')->flip()->all();
        $answers = ($ids = $about('answer')) === [] ? [] : Comment::query()->where('subject_type', 'Expense')->whereIn('subject_id', $ids)->where('user_id', $userId)->selectRaw('subject_id, max(created_at) as at')->groupBy('subject_id')->toBase()->pluck('at', 'subject_id')->all();

        // What was decided or answered somewhere else goes away by itself.
        return array_values($open->filter(function (Notice $n) use ($waiting, $questions, $answers): bool {
            [$do, $id] = array_pad(explode(':', $n->choices[0]['id'] ?? ''), 2, '');

            return match ($do) {
                'yes' => isset($waiting[$id]),
                'reply' => isset($questions[$id]),
                'answer' => ! isset($answers[$id]) || $n->created_at->gt($answers[$id]),
                default => true,
            };
        })->map(fn (Notice $n): array => [
            'id' => $n->id, 'title' => $n->title, 'lines' => $n->lines, 'choices' => $n->choices, 'url' => $n->url, 'urlLabel' => $n->url_label,
            'when' => $n->created_at->timezone('Asia/Kolkata')->format('j M, g:i a'),
        ])->all());
    }

    public function hide(string $userId, string $id): void
    {
        Notice::query()->where('user_id', $userId)->findOrFail($id)->update(['hidden_at' => now()]);
    }
}
