import { router } from '@inertiajs/react';
import { useState } from 'react';
import { Page, useCompany } from '../../app/page';
import { Button, Card, LinkAsButton, Table, Tag, type Column, type TagLook } from '../../kit';
import { rupees } from '../../lib/money';
import { ProfitTabs } from './profit-tabs';
import { ScoreRing } from './score-ring';

interface Part {
    id: string;
    title: string;
    points: number | null;
    how: string;
    better: string | null;
    path: string;
}

interface Group {
    group: string;
    paise: number;
    usualPaise: number | null;
    share: number | null;
    perPersonPaise: number | null;
    state: 'healthy' | 'watch' | 'check' | 'new';
}

interface Suggestion {
    id: string;
    title: string;
    detail: string;
    paise: number | null;
    path: string;
    button: string;
    askCa: string | null;
}

interface Props {
    month: string;
    name: string;
    before: string;
    after: string | null;
    iq: { score: number | null; words: string; parts: Part[] };
    scoreBefore: number | null;
    spending: Group[];
    suggestions: Suggestion[];
    hasCa: boolean;
}

const whole = (paise: number) => rupees(Math.round(paise / 100) * 100);
const states: Record<Group['state'], { look: TagLook; words: string }> = {
    healthy: { look: 'good', words: 'Healthy' },
    watch: { look: 'warn', words: 'Watch' },
    check: { look: 'bad', words: 'Check' },
    new: { look: 'info', words: 'New' },
};

export default function Review({ month, name, before, after, iq, scoreBefore, spending, suggestions, hasCa }: Props) {
    const company = useCompany();
    const [all, setAll] = useState(false);
    const at = (when: string) => company.url(`/profit/review?month=${when}`);
    const change = iq.score !== null && scoreBefore !== null ? iq.score - scoreBefore : 0;
    const showPeople = spending.some((group) => group.perPersonPaise !== null);

    const columns: Column<Group>[] = [
        { key: 'group', title: 'Group', main: true, show: (row) => row.group },
        { key: 'paise', title: name, show: (row) => whole(row.paise), number: true },
        { key: 'usual', title: 'Usual month', show: (row) => (row.usualPaise === null ? 'Not known' : whole(row.usualPaise)), number: true },
        { key: 'share', title: 'Of income', show: (row) => (row.share === null ? '' : `${row.share}%`), number: true },
        ...(showPeople ? [{ key: 'person', title: 'For each person', show: (row: Group) => (row.perPersonPaise === null ? '' : whole(row.perPersonPaise)), number: true }] : []),
        { key: 'state', title: 'Health', show: (row) => <Tag look={states[row.state].look}>{states[row.state].words}</Tag> },
    ];

    return (
        <Page title="Monthly review" note={`${name}. Made from your own entries.`}>
            <ProfitTabs current="review" />
            <nav aria-label="Months" className="flex flex-wrap gap-2">
                <LinkAsButton href={at(before)}>Month before</LinkAsButton>
                {after && <LinkAsButton href={at(after)}>Month after</LinkAsButton>}
            </nav>
            <Card title="Financial IQ">
                <div className="flex flex-wrap items-center gap-6">
                    {iq.score === null ? (
                        <p className="max-w-xl">There is not enough data for a score yet. Add your bank statement, invoices and bills. Then you see how healthy your money is.</p>
                    ) : (
                        <>
                            <ScoreRing score={iq.score} />
                            <div>
                                <p className="text-2xl font-bold">{iq.words}</p>
                                <p className="text-muted">
                                    {scoreBefore === null ? 'This is your first score.' : change === 0 ? 'The same as the month before.' : `${Math.abs(change)} ${change > 0 ? 'more' : 'less'} than the month before.`}
                                </p>
                                <p className="text-muted">80 and above is healthy.</p>
                            </div>
                        </>
                    )}
                </div>
                <ul className="mt-5 divide-y divide-line">
                    {iq.parts.map((part) => (
                        <li key={part.id} className="py-3">
                            <div className="flex items-center justify-between gap-4">
                                <p className="text-lg font-semibold">{part.title}</p>
                                <p className="font-semibold tabular-nums">{part.points === null ? 'Not known yet' : `${part.points} of 20`}</p>
                            </div>
                            <div aria-hidden="true" className="my-1.5 h-2 rounded-full bg-line">
                                <div className="h-2 rounded-full bg-brand" style={{ width: `${(part.points ?? 0) * 5}%` }} />
                            </div>
                            <p>{part.how}</p>
                            {part.better && (
                                <p className="flex flex-wrap items-center justify-between gap-x-4 text-muted">
                                    {part.better}
                                    <LinkAsButton href={company.url(part.path)}>
                                        Open<span className="sr-only"> {part.title}</span>
                                    </LinkAsButton>
                                </p>
                            )}
                        </li>
                    ))}
                </ul>
            </Card>
            <Card title="Ideas for you" action={suggestions.length > 3 && <Button onClick={() => setAll(!all)}>{all ? 'Show fewer' : `See all ${suggestions.length}`}</Button>}>
                {suggestions.length === 0 && <p>No ideas this month. Your costs look as usual.</p>}
                <ul className="divide-y divide-line">
                    {(all ? suggestions : suggestions.slice(0, 3)).map((idea) => (
                        <li key={idea.id} className="py-4">
                            <div className="flex flex-wrap items-baseline justify-between gap-x-4">
                                <p className="text-lg font-semibold">{idea.title}</p>
                                {idea.paise !== null && <p className="font-bold tabular-nums">{whole(idea.paise)}</p>}
                            </div>
                            <p className="mb-3">{idea.detail}</p>
                            <div className="flex flex-wrap gap-2">
                                {idea.askCa && hasCa && !company.preview && (
                                    <Button look="main" onClick={() => router.post(company.url('/profit/review/ask-ca'), { what: idea.id, month }, { preserveScroll: true })}>
                                        Ask my CA
                                    </Button>
                                )}
                                <LinkAsButton href={company.url(idea.path)}>{idea.button}</LinkAsButton>
                                {!company.preview && (
                                    <Button onClick={() => router.post(company.url('/profit/review/dismiss'), { what: idea.id }, { preserveScroll: true })}>
                                        Not for me<span className="sr-only">: {idea.title}</span>
                                    </Button>
                                )}
                            </div>
                        </li>
                    ))}
                </ul>
            </Card>
            {spending.length > 0 && (
                <section className="space-y-3">
                    <h2 className="text-lg font-bold">Spending health</h2>
                    <Table title="Spending health" columns={columns} rows={spending} rowKey={(row) => row.group} empty={null} />
                </section>
            )}
            <p className="text-muted">We compare you only with your own months before, not with other companies.</p>
        </Page>
    );
}
