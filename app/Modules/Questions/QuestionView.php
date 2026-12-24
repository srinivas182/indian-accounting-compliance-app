<?php

declare(strict_types=1);

namespace App\Modules\Questions;

use App\Modules\Approvals\Models\Comment;
use App\Modules\Companies\Enums\Ability;
use App\Modules\Companies\Models\Membership;
use App\Modules\Companies\Support\CurrentMember;
use App\Modules\Questions\Models\Question;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

final readonly class QuestionView
{
    public function __construct(private CurrentMember $member, private AskQuestion $ask) {}

    /**
     * For the page of one entry.
     *
     * @return array{type: string, id: string, list: list<array<string, mixed>>, people: list<array{value: string, label: string}>}
     */
    public function about(Model $subject): array
    {
        $type = class_basename($subject);
        $id = (string) $subject->getKey();
        $mayAsk = $this->member->may(Ability::AskQuestions);

        return [
            'type' => $type, 'id' => $id,
            'list' => $this->many(Question::query()->with('asker', 'assignee')->where('subject_type', $type)->where('subject_id', $id)->oldest()->get()->filter($this->maySee(...))->values()),
            'people' => $mayAsk ? $this->people($subject) : [],
        ];
    }

    /** @return list<array{value: string, label: string}> */
    public function people(?Model $subject = null): array
    {
        return array_values($this->ask->people($this->member->get(), $subject)->map(fn (Membership $m): array => ['value' => $m->user_id, 'label' => "{$m->user->name}, {$m->role->label()}"])->all());
    }

    /**
     * @param  Collection<int, Question>  $questions
     * @return list<array<string, mixed>>
     */
    public function many(Collection $questions): array
    {
        $answers = Comment::query()->with('user')->where('subject_type', 'Question')->whereIn('subject_id', $questions->modelKeys())->oldest()->get()->groupBy('subject_id');
        $me = $this->member->userId();

        return array_values($questions->map(fn (Question $q): array => [
            'id' => $q->id, 'about' => $q->about, 'path' => Subjects::path($q->subject_type, $q->subject_id), 'body' => $q->body, 'by' => $q->asker->name, 'to' => $q->assignee->name, 'when' => $q->created_at->timezone('Asia/Kolkata')->format('j M, g:i a'),
            'state' => $q->state, 'isLate' => $q->state === 'open' && $q->due_on->toDateString() < now('Asia/Kolkata')->toDateString(), 'due' => $q->due_on->format('j M'),
            'answers' => $answers->get($q->id)?->map(fn (Comment $c): array => ['id' => $c->id, 'by' => $c->user->name, 'body' => $c->body, 'when' => $c->created_at->timezone('Asia/Kolkata')->format('j M, g:i a')])->all() ?? [],
            'mayAnswer' => $q->state !== 'closed', 'mayClose' => $q->state !== 'closed' && ($q->asked_by === $me || $this->member->may(Ability::ManageCompany)), 'forMe' => $q->state === 'open' ? $q->assigned_to === $me : ($q->state === 'answered' && $q->asked_by === $me),
        ])->all());
    }

    /** The two people, and everyone who works with questions. */
    public function maySee(Question $q): bool
    {
        return in_array($this->member->userId(), [$q->asked_by, $q->assigned_to], true) || $this->member->may(Ability::ManageCompany);
    }
}
