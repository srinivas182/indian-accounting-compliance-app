<?php

declare(strict_types=1);

namespace App\Modules\Questions\Http;

use App\Modules\Companies\Enums\Ability;
use App\Modules\Companies\Support\CurrentMember;
use App\Modules\Questions\AskQuestion;
use App\Modules\Questions\Models\Question;
use App\Modules\Questions\QuestionView;
use App\Modules\Questions\Subjects;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final readonly class QuestionController
{
    public function __construct(private CurrentMember $member, private AskQuestion $ask, private QuestionView $view) {}

    public function index(Request $request): Response
    {
        $show = $request->string('show')->toString() === 'closed' ? 'closed' : 'open';
        $questions = Question::query()->with('asker', 'assignee')->when($show === 'closed', fn ($q) => $q->where('state', 'closed')->latest('closed_at'), fn ($q) => $q->open()->orderBy('due_on'))->limit(200)->get()->filter($this->view->maySee(...))->values();
        $list = $this->view->many($questions);
        usort($list, fn (array $a, array $b): int => $b['forMe'] <=> $a['forMe']);

        return Inertia::render('questions/index', ['show' => $show, 'questions' => $list, 'people' => $this->member->may(Ability::AskQuestions) ? $this->view->people() : []]);
    }

    public function store(Request $request, Subjects $subjects): RedirectResponse
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'max:1000'], 'to' => ['nullable', 'uuid'], 'type' => ['nullable', Rule::in(Subjects::TYPES)], 'id' => ['nullable', 'required_with:type', 'uuid'],
        ], ['body.required' => 'Write your question.']);
        $subject = isset($data['type']) ? ($subjects->find($data['type'], $data['id']) ?? abort(404)) : null;
        $question = $this->explain('body', fn (): Question => $this->ask->ask($this->member->get()->load('user'), $data['body'], $subject, $data['to'] ?? null));

        return back()->with('done', "Sent to {$question->assignee->name}.");
    }

    public function answer(Request $request, string $company, string $id): RedirectResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:1000']], ['body.required' => 'Write something first.']);
        $question = $this->find($id);
        $this->explain('body', fn () => $this->ask->answer($question, $this->member->get()->load('user'), $data['body']));

        return back()->with('done', 'Sent.');
    }

    public function close(string $company, string $id): RedirectResponse
    {
        $question = $this->find($id);
        abort_unless($question->asked_by === $this->member->userId() || $this->member->may(Ability::ManageCompany), 403);
        $this->ask->close($question);

        return back()->with('done', 'Closed.');
    }

    private function find(string $id): Question
    {
        $question = Question::query()->with('asker', 'assignee')->findOrFail($id);
        abort_unless($this->view->maySee($question), 404);

        return $question;
    }

    /**
     * @template T
     *
     * @param  callable(): T  $work
     * @return T
     */
    private function explain(string $field, callable $work): mixed
    {
        try {
            return $work();
        } catch (DomainException $e) {
            throw ValidationException::withMessages([$field => $e->getMessage()]);
        }
    }
}
