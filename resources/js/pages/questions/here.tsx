import { Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { useCompany } from '../../app/page';
import { Button, Card, Field, Select, Tag } from '../../kit';

export interface QuestionView {
    id: string;
    about: string;
    path: string | null;
    body: string;
    by: string;
    to: string;
    when: string;
    state: 'open' | 'answered' | 'closed';
    isLate: boolean;
    due: string;
    answers: { id: string; by: string; body: string; when: string }[];
    mayAnswer: boolean;
    mayClose: boolean;
    forMe: boolean;
}

export interface EntryQuestions {
    type: string;
    id: string;
    list: QuestionView[];
    people: Person[];
}

export interface Person {
    value: string;
    label: string;
}

/** Questions about the entry on this page, and a way to ask one. */
export function QuestionsHere({ type, id, list, people }: EntryQuestions) {
    const company = useCompany();
    const [asking, setAsking] = useState(false);
    const mayAsk = people.length > 0 && !company.preview;
    if (list.length === 0 && !mayAsk) return null;

    return (
        <Card title="Questions" action={mayAsk && !asking && <Button onClick={() => setAsking(true)}>Ask a question</Button>}>
            {asking && <AskForm about={{ type, id }} people={people} onDone={() => setAsking(false)} />}
            {list.length === 0 && !asking && <p className="text-muted">Nobody has asked about this.</p>}
            <ul className="space-y-4">
                {list.map((question) => (
                    <li key={question.id}>
                        <QuestionThread question={question} />
                    </li>
                ))}
            </ul>
        </Card>
    );
}

export function AskForm({ about, people, onDone }: { about?: { type: string; id: string }; people: Person[]; onDone: () => void }) {
    const company = useCompany();
    const form = useForm({ body: '', to: '', ...about });

    return (
        <form
            noValidate
            className="mb-4 space-y-4"
            onSubmit={(event) => {
                event.preventDefault();
                form.post(company.url('/questions'), { preserveScroll: true, onSuccess: onDone });
            }}
        >
            <Field label="Your question" value={form.data.body} onChange={(event) => form.setData('body', event.target.value)} error={form.errors.body} />
            <Select label="Who should answer?" empty="The accountant, or the owner" options={people} value={form.data.to} onChange={(event) => form.setData('to', event.target.value)} />
            <div className="flex gap-2">
                <Button type="submit" look="main" busy={form.processing}>
                    Send
                </Button>
                <Button onClick={onDone}>Cancel</Button>
            </div>
        </form>
    );
}

const words = { open: 'Waits for an answer', answered: 'Answered', closed: 'Closed' } as const;

/** One question with its answers. */
export function QuestionThread({ question, linked = false }: { question: QuestionView; linked?: boolean }) {
    const company = useCompany();
    const url = company.url(`/questions/${question.id}`);
    const form = useForm({ body: '' });

    return (
        <article id={question.id} className="scroll-mt-24 space-y-2">
            <div className="flex flex-wrap items-center gap-2">
                <Tag look={question.isLate ? 'bad' : question.state === 'open' ? 'warn' : question.state === 'answered' ? 'info' : 'quiet'}>{question.isLate ? 'Late' : words[question.state]}</Tag>
                {linked &&
                    (question.path ? (
                        <Link href={company.url(question.path)} className="inline-flex min-h-11 items-center font-semibold text-brand-dark underline underline-offset-4">
                            {question.about}
                        </Link>
                    ) : (
                        <span className="font-semibold">{question.about}</span>
                    ))}
            </div>
            <div className="rounded-xl bg-soft px-4 py-2.5">
                <p className="text-muted">
                    <strong className="text-ink">{question.by}</strong> asks {question.to}, {question.when}
                </p>
                <p className="wrap-anywhere whitespace-pre-wrap">{question.body}</p>
            </div>
            {question.answers.map((answer) => (
                <div key={answer.id} className="ml-6 rounded-xl bg-brand-soft px-4 py-2.5">
                    <p>
                        <strong>{answer.by}</strong>, {answer.when}
                    </p>
                    <p className="wrap-anywhere whitespace-pre-wrap">{answer.body}</p>
                </div>
            ))}
            {!company.preview && question.mayAnswer && (
                <form
                    noValidate
                    className="flex flex-wrap items-end gap-2"
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.post(`${url}/answer`, { preserveScroll: true, onSuccess: () => form.reset() });
                    }}
                >
                    <Field className="min-w-52 grow" label="Answer" value={form.data.body} onChange={(event) => form.setData('body', event.target.value)} error={form.errors.body} />
                    <Button type="submit" className="min-h-12" busy={form.processing}>
                        Send
                    </Button>
                    {question.mayClose && (
                        <Button className="min-h-12" onClick={() => router.post(`${url}/close`, {}, { preserveScroll: true })}>
                            Close it
                        </Button>
                    )}
                </form>
            )}
        </article>
    );
}
