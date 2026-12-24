<?php

declare(strict_types=1);

namespace App\Modules\Questions;

use App\Modules\Approvals\Models\Comment;
use App\Modules\Companies\Enums\Role;
use App\Modules\Companies\Models\Membership;
use App\Modules\History\History;
use App\Modules\Identity\Models\User;
use App\Modules\Questions\Models\Question;
use App\Support\Company\CompanyContext;
use App\Support\Messages\Message;
use App\Support\Messages\Messenger;
use DomainException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** Asks, answers and closes questions, and tells the other person each time. */
final readonly class AskQuestion
{
    private const DAYS = 3;

    public function __construct(private Subjects $subjects, private Messenger $messenger, private CompanyContext $context, private History $history) {}

    /** @throws DomainException when nobody can answer it */
    public function ask(Membership $by, string $body, ?Model $subject = null, ?string $to = null): Question
    {
        $people = $this->people($by, $subject);
        // The accountant first, then the owner, then anyone else who can see it.
        $person = $to === null ? $people->sortBy(fn (Membership $m): int => match ($m->role) {
            Role::Accountant => 0, Role::Owner => 1, default => 2,
        })->first() : $people->firstWhere('user_id', $to);

        if ($person === null) {
            throw new DomainException($to === null ? 'There is nobody else who can answer this. Invite a person first.' : 'This person cannot see the entry. Choose someone else.');
        }

        return DB::transaction(function () use ($by, $body, $subject, $person): Question {
            $question = Question::create([
                'subject_type' => $subject === null ? null : class_basename($subject), 'subject_id' => $subject?->getKey(), 'about' => $subject === null ? 'General question' : $this->subjects->name($subject),
                'month' => $subject === null ? null : $this->subjects->day($subject)?->copy()->startOfMonth(), 'body' => $body, 'asked_by' => $by->user_id, 'assigned_to' => $person->user_id,
                'due_on' => now('Asia/Kolkata')->addDays(self::DAYS)->toDateString(),
            ]);
            $this->history->record('question.asked', $question, after: ['name' => $person->user->name, 'about' => $question->about]);
            $this->tell($person->user, "{$by->user->name} has a question", $question, $body, 'Answer');

            return $question;
        });
    }

    public function answer(Question $question, Membership $by, string $body): void
    {
        if ($question->state === 'closed') {
            throw new DomainException('This question is closed already.');
        }

        DB::transaction(function () use ($question, $by, $body): void {
            Comment::create(['subject_type' => 'Question', 'subject_id' => $question->id, 'user_id' => $by->user_id, 'body' => $body]);
            $isAsker = $by->user_id === $question->asked_by;
            $question->update($isAsker ? ['state' => 'open'] : ['state' => 'answered', 'answered_at' => now()]);
            $this->tell($isAsker ? $question->assignee : $question->asker, $isAsker ? "{$by->user->name} asks again" : "{$by->user->name} answered", $question, $body, $isAsker ? 'Answer' : 'See the answer');
        });
    }

    public function close(Question $question): void
    {
        $question->update(['state' => 'closed', 'closed_at' => now()]);
        $this->history->record('question.closed', $question, after: ['about' => $question->about]);
    }

    /** @return Collection<int, Membership> who could answer */
    public function people(Membership $by, ?Model $subject): Collection
    {
        return Membership::query()->with('user')->where('company_id', $this->context->requireCompanyId())->whereNull('ended_at')->where('user_id', '!=', $by->user_id)->get()
            ->filter(fn (Membership $m): bool => $subject === null ? $m->role !== Role::Staff : $this->subjects->opensFor($subject, $m))->values();
    }

    private function tell(User $person, string $title, Question $question, string $body, string $button): void
    {
        $company = $this->context->requireCompanyId();
        $this->messenger->toPerson($person, new Message(
            template: 'question', title: $title, lines: ["About {$question->about}:", $body], button: $button, url: url("/c/{$company}/questions#{$question->id}"), payloads: ["{$company}|reply:{$question->id}"],
        ));
    }
}
