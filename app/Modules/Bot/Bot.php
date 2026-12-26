<?php

declare(strict_types=1);

namespace App\Modules\Bot;

use App\Modules\Approvals\Actions\Decide;
use App\Modules\Approvals\Models\Comment;
use App\Modules\Companies\Enums\Ability;
use App\Modules\Companies\Support\CurrentMember;
use App\Modules\Documents\Actions\StoreDocument;
use App\Modules\Expenses\Actions\AddBill;
use App\Modules\Expenses\Actions\CancelExpense;
use App\Modules\Expenses\Actions\SaveExpense;
use App\Modules\Expenses\Enums\ExpenseStatus;
use App\Modules\Expenses\Enums\PaidFrom;
use App\Modules\Expenses\Events\ExpenseSettled;
use App\Modules\Expenses\Models\Category;
use App\Modules\Expenses\Models\Expense;
use App\Modules\Expenses\Models\Payee;
use App\Modules\Expenses\Support\CashADay;
use App\Modules\Expenses\Support\CategoryGuesser;
use App\Modules\Expenses\Support\DuplicateFinder;
use App\Modules\Expenses\Support\TypedExpense;
use App\Modules\History\History;
use App\Modules\Months\MonthIsClosed;
use App\Modules\Plans\PlanState;
use App\Modules\Questions\AskQuestion;
use App\Modules\Questions\Models\Question;
use App\Support\Money\Rupees;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Talks with one person in one company, on WhatsApp and on the website.
 * It uses the same actions as the pages, so the same rules hold. It asks for one thing at a time.
 */
final readonly class Bot
{
    private const UNDO = '/^(undo|wrong|that is wrong|that\'s wrong|cancel|cancel it|delete it|remove it|galat|no wrong)[.! ]*$/i';

    private const HELLO = '/^(hi+|hello|hey|help|menu|start|namaste|vanakkam|good (morning|afternoon|evening)|\?)[.! ]*$/i';

    public function __construct(
        private CurrentMember $member, private Questions $questions, private CategoryGuesser $guesser, private SaveExpense $save, private CancelExpense $cancel,
        private AddBill $addBill, private StoreDocument $store, private DuplicateFinder $duplicates, private Decide $decide, private History $history, private AskQuestion $ask, private PlanState $plan, private PayAdvice $advice,
    ) {}

    public function answer(Incoming $in, Talk $talk): Reply
    {
        // After a plan ended, questions are still answered. Nothing new is written.
        $isAsking = $in->file === null && ($in->choice === null || str_starts_with($in->choice, 'ask:'));

        if (! $isAsking && $this->plan->isReadOnly()) {
            return new Reply($this->plan->why());
        }

        try {
            $reply = match (true) {
                $in->choice !== null => $this->choice($in->choice, $talk),
                $in->file !== null => $this->file($in, $talk),
                default => $this->words(trim((string) preg_replace('/\s+/u', ' ', $in->text)), $talk),
            };
        } catch (MonthIsClosed $e) {
            $reply = new Reply($e->getMessage());
        }

        $talk->save();

        return $reply;
    }

    private function words(string $text, Talk $talk): Reply
    {
        if (preg_match(self::UNDO, $text) === 1) {
            return $this->undo($talk->about !== null && $talk->step !== null ? $talk->about : $talk->last, $talk);
        }

        if ($text === '' || preg_match(self::HELLO, $text) === 1) {
            return $this->hello();
        }

        $text = TypedExpense::plainDigits($text);
        $isQuestion = preg_match('/\?\s*$|^(how|what|who|which|show|when|did|do|does|is|are|any|tell|kitna|kya)\b/i', $text) === 1;

        if ($talk->step !== null && ($reply = $this->typed($text, $isQuestion, $talk)) !== null) {
            return $reply;
        }

        $hasNoBill = PayAdvice::hasNoBill($text);
        $isBefore = PayAdvice::isBefore($text);
        $typed = TypedExpense::read($isBefore || $hasNoBill ? PayAdvice::facts($text) : $text, $this->guesser);

        // "I need to pay 12000 to Kishore, he cannot give a bill": advice comes before the money goes.
        if ($isBefore && $typed->amountPaise !== null && $typed->amountPaise > 0) {
            return $this->before($typed, $hasNoBill, PayAdvice::isSplit($text), $talk);
        }

        if (PayAdvice::isSplit($text) && ($isQuestion || $talk->plan !== null || $typed->amountPaise === null || $typed->amountPaise < 1000)) {
            return new Reply($this->advice->split(), $talk->plan === null ? [] : $this->planButtons());
        }

        $subject = $this->questions->subject($text);
        $isYesterday = preg_match('/\byesterday\b/i', $text) === 1;
        $heard = null;
        $saysPaid = preg_match('/^\s*(₹|rs\b|\d)|\b(paid|spent|gave|bought|for)\b/iu', $text) === 1;

        if ($typed->amountPaise !== null && $typed->amountPaise > 0 && ! $isQuestion && ($saysPaid || $subject === null)) {
            // "राजू को ऑटो के लिए 350 दिए": our rules read the amount, and the helper finds who and what for.
            $isUnclear = $typed->categoryId === null && (preg_match('/[^\x00-\x7F₹“”‘’–]/u', $text) === 1 || preg_match('/\b(paid|spent|gave|bought|for|to|at)\b/i', $text) !== 1);
            $heard = $isUnclear ? $this->understand($text) : null;

            if ($heard !== null && $heard['subject'] === 'before_paying') {
                return $this->before($this->fuller($typed, $heard, $text), $hasNoBill || $heard['hasNoBill'], false, $talk);
            }

            if ($heard === null || $heard['subject'] === 'payment') {
                return $this->start($this->fuller($typed, $heard, $text), $isYesterday || ($heard['isYesterday'] ?? false), $talk, $hasNoBill || ($heard['hasNoBill'] ?? false));
            }
        }

        if ($subject === null) {
            $heard ??= $this->understand($text);

            // Without an amount there is nothing to advise on yet.
            if ($heard !== null && $heard['subject'] === 'before_paying') {
                return $typed->amountPaise > 0 ? $this->before($this->fuller($typed, $heard, $text), $hasNoBill || $heard['hasNoBill'], false, $talk) : new Reply('How much is it, and who gets it? For example: “Can I pay 12000 to Kishore for stationery?”');
            }

            if ($heard !== null && $heard['subject'] === 'payment') {
                return $this->start($this->fuller($typed, $heard, $text), $isYesterday || $heard['isYesterday'], $talk, $hasNoBill || $heard['hasNoBill']);
            }

            if ($heard !== null) {
                [$subject, $text] = [$heard['subject'], $heard['words']];
            }
        }

        if ($subject === null) {
            return new Reply("I did not understand that.\n\n".$this->examples(), $this->buttons());
        }

        return $this->questions->answer($subject, $text);
    }

    /** An answer to what was asked last. Null when it is something else. */
    private function typed(string $text, bool $isQuestion, Talk $talk): ?Reply
    {
        $about = (string) $talk->about;

        if (in_array($talk->step, ['reject', 'question', 'answer', 'reply'], true)) {
            return $this->note($talk->step, $about, Str::limit($text, 300, ''), $talk);
        }

        $draft = $this->draft($about);

        // The entry was finished on the website, or the person asks something new.
        if ($draft === null || $isQuestion) {
            return null;
        }

        if ($talk->step === 'amount') {
            $amount = TypedExpense::read($text, $this->guesser)->amountPaise;

            if ($amount === null || $amount <= 0) {
                return new Reply('Please send only the amount, such as 350.');
            }

            $draft->update(['amount_paise' => $amount]);
        } elseif ($talk->step === 'payee') {
            $draft->update(['payee_id' => Payee::named(Str::limit($text, 160, ''))->id]);
        } elseif ($talk->step === 'category') {
            $category = $this->guesser->guess($text);

            if ($category === null || ($category->is_private && ! $this->member->may(Ability::SeeSalaries))) {
                return new Reply('I do not know that one. Choose from the list, or use another word.', $this->categories($draft));
            }

            $draft->update(['category_id' => $category->id]);
        } elseif ($talk->step === 'date') {
            $day = $this->day($text);

            if ($day === null) {
                return new Reply('Please send the date like this: 6 Dec, or 06/12/2026.');
            }

            $draft->update(['spent_on' => $day]);
        } elseif ($talk->step === 'from' && ($from = $this->paidFrom($text)) !== null) {
            $draft->update(['paid_from' => $from]);
        } else {
            return null;
        }

        return $this->next($draft, $talk);
    }

    private function before(TypedExpense $typed, bool $hasNoBill, bool $wantsSplit, Talk $talk): Reply
    {
        $talk->plan = ['amount' => $typed->amountPaise, 'payee' => $typed->payee, 'purpose' => $typed->purpose, 'category' => $typed->categoryId, 'no_bill' => $hasNoBill];

        return new Reply($this->advice->before($typed, $hasNoBill, $wantsSplit), $this->planButtons());
    }

    /** @return list<array{id: string, title: string}> */
    private function planButtons(): array
    {
        return $this->member->may(Ability::AddExpenses) ? [['id' => 'plan:upi', 'title' => 'Paid by UPI'], ['id' => 'plan:bank', 'title' => 'Paid by bank'], ['id' => 'plan:later', 'title' => 'Save to pay later']] : [];
    }

    private function fromPlan(string $how, Talk $talk): Reply
    {
        $plan = $talk->plan;

        if ($plan === null || ! in_array($how, ['upi', 'bank', 'later'], true)) {
            return new Reply('This is some time ago. Type it again, such as “paid 12000 to Kishore for stationery by UPI”.');
        }

        $talk->plan = null;

        return $this->start(new TypedExpense($plan['amount'], $plan['payee'], $plan['purpose'], $how === 'later' ? null : $how, $plan['category']), false, $talk, $plan['no_bill'] && $how !== 'later', $how === 'later');
    }

    private function start(TypedExpense $typed, bool $isYesterday, Talk $talk, bool $hasNoBill = false, bool $isLater = false): Reply
    {
        if (! $this->member->may(Ability::AddExpenses)) {
            return new Reply('You can look and ask here, but not add expenses.', $this->buttons());
        }

        if ($this->plan->isReadOnly()) {
            return new Reply($this->plan->why());
        }

        $draft = Expense::create([
            'no_bill_reason' => $hasNoBill ? 'The shop gave no bill' : null, 'paid_from' => $isLater ? PaidFrom::NotPaid : null,
            'added_by' => $this->member->userId(), 'came_from' => $talk->channel, 'amount_paise' => $typed->amountPaise, 'purpose' => $typed->purpose, 'category_id' => $typed->categoryId, 'paid_how' => $typed->paidHow,
            'payee_id' => $typed->payee === null ? null : Payee::named($typed->payee)->id, 'spent_on' => $isYesterday ? now('Asia/Kolkata')->subDay()->toDateString() : now('Asia/Kolkata')->toDateString(),
        ]);

        return $this->next($draft, $talk);
    }

    private function file(Incoming $in, Talk $talk): Reply
    {
        if (! $this->member->may(Ability::AddExpenses)) {
            return new Reply('You can look and ask here, but not add bills.', $this->buttons());
        }

        try {
            $document = $this->store->bytes((string) $in->file, $in->fileName);
        } catch (RuntimeException) {
            return new Reply('I can only read a photo (JPG or PNG) or a PDF.');
        }

        $draft = $this->addBill->handle($document, $this->member->userId(), $talk->channel, now: true)->refresh();
        $last = $talk->last === null ? null : $this->mine($talk->last);

        // "Paid 350 for auto", and then its photo.
        if ($last !== null && $last->bill_id === null && $last->cancelled_at === null && $last->status !== ExpenseStatus::Draft && $last->created_at->gt(now()->subHour())
            && ($draft->amount_paise === null || $draft->amount_paise === $last->amount_paise)) {
            return new Reply('Is this the bill for '.$this->short($last).'?', [
                ['id' => "same:{$draft->id}:{$last->id}", 'title' => 'Yes'],
                ['id' => "new:{$draft->id}", 'title' => 'No, a new bill'],
            ]);
        }

        return $this->next($draft, $talk);
    }

    /**
     * Several bills at once are read in the background, and finished on the page for bills.
     *
     * @param  list<UploadedFile>  $files
     */
    public function several(array $files): Reply
    {
        if (! $this->member->may(Ability::AddExpenses)) {
            return new Reply('You can look and ask here, but not add bills.', $this->buttons());
        }

        if ($this->plan->isReadOnly()) {
            return new Reply($this->plan->why());
        }

        foreach ($files as $file) {
            $this->addBill->handle($this->store->upload($file), $this->member->userId(), 'website');
        }

        return new Reply('I have '.count($files).' bills and I am reading them. Check each one, then save it.', url: $this->url('/bills'), urlLabel: 'Check the bills');
    }

    /** Asks for the first thing that is missing, and saves when nothing is. */
    private function next(Expense $draft, Talk $talk, bool $isDifferent = false): Reply
    {
        $draft->load('payee', 'category', 'bill');
        $read = $draft->bill_id !== null && $talk->about !== $draft->id ? $this->whatWeRead($draft) : '';

        if ($draft->amount_paise === null) {
            $talk->wait('amount', $draft->id);
            $isForeign = $draft->bill?->billFacts()->isForeign() ?? false;

            return new Reply($read.($isForeign ? 'This bill is in another currency. How much was paid in rupees?' : 'What is the total amount?'));
        }

        if ($draft->category_id === null) {
            $talk->wait('category', $draft->id);

            return new Reply($read.'What was it for? Choose, or type a word.', $this->categories($draft));
        }

        if ($draft->payee_id === null) {
            $talk->wait('payee', $draft->id);

            return new Reply($read.'Who was paid? Type the name of the shop or person.');
        }

        if ($draft->spent_on === null) {
            $talk->wait('date', $draft->id);

            return new Reply($read.'Which day was it? Type the date, or choose.', [['id' => "day:{$draft->id}:0", 'title' => 'Today'], ['id' => "day:{$draft->id}:1", 'title' => 'Yesterday']]);
        }

        if ($draft->paid_from === null) {
            $talk->wait('from', $draft->id);

            return new Reply(($read === '' ? $this->short($draft).".\n\n" : $read).'How was it paid?', Choices::paidFrom($draft));
        }

        $same = $isDifferent ? null : $this->duplicates->find($draft->id, $draft->bill_id, $draft->payee_id, $draft->amount_paise, $draft->spent_on->toDateString(), $draft->bill_number);

        if ($same !== null) {
            $talk->wait('same', $draft->id);

            return new Reply("{$same->why} Is it the same one?", [['id' => "undo:{$draft->id}", 'title' => 'Yes, the same'], ['id' => "different:{$draft->id}", 'title' => 'No, save it']]);
        }

        $expense = $this->save->handle($draft, ['payee' => (string) $draft->payee?->name]);
        $talk->done();
        $talk->last = $expense->id;
        $voucher = $expense->load('voucher')->voucher?->number;
        $hasReason = $expense->bill_id === null && filled($expense->no_bill_reason);
        $needsBill = $expense->bill_id === null && ! $hasReason;

        return new Reply(implode("\n", array_filter([
            ($expense->status === ExpenseStatus::Waiting ? 'Sent for approval: ' : 'Saved: ').$this->short($expense).'.',
            $hasReason ? ($voucher === null ? 'The voucher is made after approval.' : "Voucher {$voucher} is made for the full amount.").' Add a photo of a signed note if you can.' : null,
            CashADay::isTooMuch($expense) ? "\nTake care: this is more than ₹10,000 in cash to one person in a day. It is usually not allowed as an expense for tax. Next time pay by UPI or bank." : null,
            $needsBill ? "\nSend a photo of the bill now, or say there is none." : null,
        ])), [
            ...($needsBill && $expense->paid_from !== PaidFrom::NotPaid ? [['id' => "nobill:{$expense->id}", 'title' => 'There is no bill']] : []),
            ['id' => "undo:{$expense->id}", 'title' => 'Wrong, undo'],
        ], $this->url("/expenses/{$expense->id}"), 'Open it');
    }

    private function choice(string $choice, Talk $talk): Reply
    {
        [$do, $id, $more] = array_pad(explode(':', $choice, 3), 3, '');

        if ($do === 'ask') {
            return isset(Questions::SUBJECTS[$id]) ? $this->questions->answer($id, '') : $this->hello();
        }

        if ($do === 'plan') {
            return $this->fromPlan($id, $talk);
        }

        if (! Str::isUuid($id)) {
            return $this->hello();
        }

        if ($do === 'reply') {
            $question = $this->question($id);

            if ($question === null) {
                return new Reply('This question is closed already.');
            }

            $talk->wait('reply', $id);

            return new Reply("About {$question->about}:\n“{$question->body}”\n\nType your answer.");
        }

        if (in_array($do, ['yes', 'reject', 'question', 'answer'], true)) {
            return $this->approval($do, $id, $more, $talk);
        }

        if ($do === 'undo') {
            return $this->undo($id, $talk);
        }

        if ($do === 'nobill') {
            return $this->noBill($id);
        }

        $draft = $this->draft($id);

        if ($draft === null) {
            return new Reply('This one is finished already.');
        }

        // Keeps "next" from repeating what was read.
        $talk->about = $draft->id;

        return match ($do) {
            'from' => $this->with($draft, ['paid_from' => PaidFrom::tryFrom($more)], $talk),
            'for' => $this->with($draft, ['category_id' => Category::query()->whereKey(Str::isUuid($more) ? $more : null)->when(! $this->member->may(Ability::SeeSalaries), fn ($q) => $q->where('is_private', false))->first()?->id], $talk),
            'day' => $this->with($draft, ['spent_on' => now('Asia/Kolkata')->subDays($more === '1' ? 1 : 0)->toDateString()], $talk),
            'different' => $this->next($draft, $talk, isDifferent: true),
            'same' => $this->attach($draft, $more, $talk),
            default => $this->next($draft, $talk),
        };
    }

    /** @param array<string, mixed> $values */
    private function with(Expense $draft, array $values, Talk $talk): Reply
    {
        $draft->update($values);

        return $this->next($draft, $talk);
    }

    private function approval(string $do, string $id, string $amount, Talk $talk): Reply
    {
        if ($do === 'answer') {
            $talk->wait('answer', $id);

            return new Reply('Type your answer.');
        }

        $expense = Expense::query()->visible()->with('payee', 'adder')->find($id);

        if ($expense === null || (string) $expense->amount_paise !== $amount) {
            return new Reply('This has changed since. Look at it again before you decide.', url: $this->url('/approvals'), urlLabel: 'Open approvals');
        }

        if ($do === 'yes') {
            try {
                $this->decide->handle($id, $this->member->get(), true);
            } catch (DomainException $e) {
                return new Reply($e->getMessage());
            }

            return new Reply('Approved: '.$this->short($expense).". {$expense->adder->name} is told.", [['id' => 'ask:approvals', 'title' => 'Next one']]);
        }

        $talk->wait($do, $id);

        return new Reply($do === 'reject' ? "Why not? Write a few words for {$expense->adder->name}." : "What do you want to ask {$expense->adder->name}?");
    }

    private function note(string $step, string $id, string $text, Talk $talk): Reply
    {
        $talk->done();

        try {
            if ($step === 'reply') {
                $question = $this->question($id) ?? throw new DomainException('This question is closed already.');
                $this->ask->answer($question, $this->member->get()->loadMissing('user'), $text);

                return new Reply('Sent. Thank you.');
            }

            if ($step === 'answer') {
                $expense = $this->mine($id) ?? throw new DomainException('I cannot find this expense any more.');
                Comment::create(['subject_type' => 'Expense', 'subject_id' => $expense->id, 'user_id' => $this->member->userId(), 'body' => $text]);

                return new Reply('Your answer is saved with the expense.', url: $this->url("/expenses/{$expense->id}"), urlLabel: 'Open it');
            }

            $expense = $step === 'reject' ? $this->decide->handle($id, $this->member->get(), false, $text) : $this->decide->ask($id, $this->member->get(), $text);
        } catch (DomainException $e) {
            return new Reply($e->getMessage());
        }

        return new Reply($step === 'reject' ? "Not approved. {$expense->adder->name} is told why." : "Your question is sent to {$expense->adder->name}.");
    }

    private function undo(?string $id, Talk $talk): Reply
    {
        $expense = $id === null ? null : $this->mine($id);
        $talk->done();

        if ($expense === null || $expense->cancelled_at !== null) {
            return new Reply('There is nothing to undo.');
        }

        if ($expense->status === ExpenseStatus::Draft) {
            $expense->update(['cancelled_at' => now()]);
        } else {
            try {
                $this->cancel->handle($expense->load('payee'));
            } catch (DomainException $e) {
                return new Reply($e->getMessage());
            }
        }

        $talk->last = null;

        return new Reply('Undone. Send it again when you are ready.');
    }

    private function noBill(string $id): Reply
    {
        $expense = $this->mine($id);

        if ($expense === null || $expense->bill_id !== null || $expense->cancelled_at !== null) {
            return new Reply('This one has a bill, or it was cancelled.');
        }

        $expense->update(['no_bill_reason' => 'The shop gave no bill']);
        $this->history->record('expense.no_bill', $expense, after: ['name' => $expense->payee?->name, 'amount_paise' => $expense->amount_paise, 'note' => $expense->no_bill_reason]);
        ExpenseSettled::dispatch($expense);
        $number = $expense->load('voucher')->voucher?->number;

        return new Reply($number === null ? 'Fine. The voucher is made after approval.' : "Fine. Voucher {$number} is made in the name of {$expense->payee?->name}.", url: $this->url("/expenses/{$expense->id}"), urlLabel: 'Open it');
    }

    /** The photo belongs to an expense that was typed before. */
    private function attach(Expense $draft, string $id, Talk $talk): Reply
    {
        $expense = Str::isUuid($id) ? $this->mine($id) : null;

        if ($expense === null || $expense->bill_id !== null || $expense->cancelled_at !== null) {
            return $this->next($draft, $talk);
        }

        $billId = $draft->bill_id;
        $draft->update(['cancelled_at' => now(), 'bill_id' => null]);
        $expense->update(['bill_id' => $billId, 'gst_paise' => $expense->gst_paise ?? $draft->gst_paise, 'bill_number' => $expense->bill_number ?? $draft->bill_number]);
        ExpenseSettled::dispatch($expense);
        $this->history->record('expense.bill_added', $expense, after: ['name' => $expense->payee?->name, 'amount_paise' => $expense->amount_paise]);
        $talk->done();

        return new Reply('Bill added to '.$this->short($expense).'.');
    }

    private function hello(): Reply
    {
        $name = Str::before($this->member->get()->user->name, ' ');

        return new Reply("Hello {$name}.\n\n".$this->examples(), $this->buttons());
    }

    private function examples(): string
    {
        return $this->member->may(Ability::AddExpenses)
            ? "Send a photo of a bill, or type what you paid:\n“350 to Raju for auto”\n\nYou can also ask me:"
            : 'You can ask me:';
    }

    /** @return list<array{id: string, title: string}> */
    private function buttons(): array
    {
        return array_map(fn (array $e): array => ['id' => $e['id'], 'title' => $e['title']], $this->questions->examples());
    }

    /** @return list<array{id: string, title: string}> what this company uses most comes first */
    private function categories(Expense $draft): array
    {
        $used = Expense::query()->visible()->whereNotNull('category_id')->selectRaw('category_id, count(*) as times')->groupBy('category_id')->orderByDesc('times')->limit(5)->toBase()->pluck('category_id')->flip();
        $usual = array_flip(['taxi', 'staff_meals', 'customer_meals', 'pantry', 'stationery', 'hotel', 'courier', 'software', 'train_bus']);

        return array_values($this->guesser->choices($this->member->may(Ability::SeeSalaries))
            ->sortBy(fn (Category $c): int => $used->has($c->id) ? (int) $used[$c->id] : 10 + ($usual[$c->code] ?? 90 + $c->position))->take(9)
            ->map(fn (Category $c): array => ['id' => "for:{$draft->id}:{$c->id}", 'title' => $c->name])->all());
    }

    private function whatWeRead(Expense $draft): string
    {
        if ($draft->bill?->reading === 'failed' || ($draft->amount_paise === null && $draft->payee_id === null)) {
            return "I have the bill, but I could not read it.\n\n";
        }

        $facts = array_filter([
            $draft->amount_paise === null ? null : Rupees::format($draft->amount_paise), $draft->payee?->name, $draft->spent_on?->format('j M Y'), $draft->category?->name,
        ]);

        return 'I read: '.implode(', ', $facts).".\nIf this is wrong, type “wrong”.\n\n";
    }

    private function short(Expense $expense): string
    {
        $expense->loadMissing('payee', 'category');

        return Rupees::format((int) $expense->amount_paise).($expense->payee === null ? '' : " to {$expense->payee->name}").($expense->category === null ? '' : ', '.lcfirst($expense->category->name));
    }

    private function day(string $text): ?string
    {
        if (preg_match('/\b(today|yesterday)\b/i', $text, $m) === 1) {
            return now('Asia/Kolkata')->subDays(strtolower($m[1]) === 'today' ? 0 : 1)->toDateString();
        }

        $today = CarbonImmutable::now('Asia/Kolkata')->startOfDay();
        $day = null;

        // Indian order: the day comes first.
        if (preg_match('/\b(\d{1,2})[\/.\- ](\d{1,2})(?:[\/.\- ](\d{2,4}))?\b/', $text, $m) === 1 && checkdate((int) $m[2], (int) $m[1], $year = $this->year($m[3] ?? '', $today))) {
            $day = CarbonImmutable::create($year, (int) $m[2], (int) $m[1], 0, 0, 0, 'Asia/Kolkata');
        } elseif (preg_match('/\b(\d{1,2})(?:st|nd|rd|th)?\s+(jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec)[a-z]*\s*(\d{4})?/i', $text, $m) === 1) {
            $month = (int) date('n', (int) strtotime("1 {$m[2]} 2000"));
            $year = $this->year($m[3] ?? '', $today);
            $day = checkdate($month, (int) $m[1], $year) ? CarbonImmutable::create($year, $month, (int) $m[1], 0, 0, 0, 'Asia/Kolkata') : null;
        }

        if ($day !== null && $day->gt($today) && ($m[3] ?? '') === '') {
            $day = $day->subYear();
        }

        return $day === null || $day->gt($today) || $day->year < 2015 ? null : $day->toDateString();
    }

    private function year(string $typed, CarbonImmutable $today): int
    {
        return $typed === '' ? $today->year : (strlen($typed) === 2 ? 2000 + (int) $typed : (int) $typed);
    }

    private function paidFrom(string $text): ?PaidFrom
    {
        return match (true) {
            preg_match('/\b(not (yet )?paid|not yet|unpaid|later)\b/i', $text) === 1 => PaidFrom::NotPaid,
            preg_match('/\b(advance|given)\b/i', $text) === 1 => PaidFrom::Advance,
            preg_match('/\b(company|office)\b/i', $text) === 1 => PaidFrom::Company,
            preg_match('/\b(own|my|myself|pocket|me)\b/i', $text) === 1 => PaidFrom::Own,
            default => null,
        };
    }

    private function question(string $id): ?Question
    {
        $me = $this->member->userId();

        return Question::query()->with('asker', 'assignee')->open()->where(fn ($q) => $q->where('assigned_to', $me)->orWhere('asked_by', $me))->find($id);
    }

    /**
     * Only when our own rules do not know the question, and only if the owner of this app switched it on.
     * The number itself always comes from the database, with the same checks.
     *
     * @return array{subject: string, words: string, payee: string|null, for: string, how: string|null, isYesterday: bool, hasNoBill: bool}|null
     */
    private function understand(string $text): ?array
    {
        if (config('services.bot.ai') !== true || mb_strlen($text) < 4) {
            return null;
        }

        try {
            $answer = (new QuestionAgent)->prompt(Str::limit($text, 300, ''), provider: (string) config('documents.ai_provider'), timeout: 15);
        } catch (Throwable $e) {
            report($e);

            return null;
        }

        $word = fn (string $key): string => is_string($answer[$key] ?? null) ? trim((string) preg_replace('/[^\pL\pM\pN .&-]+/u', ' ', mb_substr($answer[$key], 0, 60))) : '';
        [$subject, $about, $period] = [$word('subject'), $word('about'), $word('period')];

        if (! in_array($subject, ['payment', 'before_paying'], true) && ! isset(Questions::SUBJECTS[$subject])) {
            return null;
        }

        return [
            'subject' => $subject,
            'words' => trim('how much '.($about === '' ? '' : "at {$about}").' '.(preg_match('/^(this|last|today|yesterday)/i', $period) === 1 || $period === '' ? '' : 'in ').$period),
            'payee' => $word('paid_to') === '' ? null : $word('paid_to'), 'for' => $about,
            'how' => in_array($word('how'), ['upi', 'cash', 'card', 'bank'], true) ? $word('how') : null, 'isYesterday' => strtolower($period) === 'yesterday', 'hasNoBill' => ($answer['no_bill'] ?? false) === true,
        ];
    }

    /**
     * The amount is always the one our own rules read. The helper adds only the name and what it was for.
     *
     * @param  array{payee: string|null, for: string, how: string|null}|null  $heard
     */
    private function fuller(TypedExpense $typed, ?array $heard, string $text): TypedExpense
    {
        if ($heard === null) {
            return $typed;
        }

        $known = $heard['payee'] === null ? null : Payee::query()->where('match_name', Payee::matchName($heard['payee']))->first();

        return new TypedExpense($typed->amountPaise, $known->name ?? $heard['payee'] ?? $typed->payee, Str::limit($text, 160, ''), $typed->paidHow ?? $heard['how'], $typed->categoryId ?? $this->guesser->guess($heard['for'], $known)?->id);
    }

    /** Only this person's own entries can be changed in a chat. */
    private function mine(string $id): ?Expense
    {
        return Expense::query()->where('added_by', $this->member->userId())->find($id);
    }

    private function draft(string $id): ?Expense
    {
        return Expense::query()->where('added_by', $this->member->userId())->where('status', ExpenseStatus::Draft)->whereNull('cancelled_at')->find($id);
    }

    private function url(string $path): string
    {
        return url('/c/'.$this->member->get()->company_id.$path);
    }
}
