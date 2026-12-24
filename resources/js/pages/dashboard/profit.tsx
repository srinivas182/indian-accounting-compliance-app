import { Link, router } from '@inertiajs/react';
import { Page, useCompany } from '../../app/page';
import { Card, LinkAsButton, Message, SidePanel, Tabs } from '../../kit';
import { rupees } from '../../lib/money';
import { ProfitTabs } from '../review/profit-tabs';

interface Row {
    key: string;
    name: string;
    paise: number;
}

interface Props {
    period: string;
    name: string;
    before: string;
    after: string | null;
    month: string;
    year: string;
    isYear: boolean;
    result: { income: number; cost: number; profit: number; incomeRows: Row[]; costRows: Row[] };
    unexplained: { out: number; in: number; count: number };
    why: { name: string; paise: number; more: number; entries: { title: string; note: string; day: string; paise: number; path: string }[] } | null;
}

export default function Profit({ period, name, before, after, month, year, isYear, result, unexplained, why }: Props) {
    const company = useCompany();
    const at = (when: string) => company.url(`/profit?period=${when}`);

    return (
        <Page
            title="Profit"
            note={`Estimated, for ${name}. Your CA makes the final one.`}
            action={
                <LinkAsButton href={company.url(`/profit/download?period=${period}`)} download>
                    Download
                </LinkAsButton>
            }
        >
            <ProfitTabs current="profit" />
            <div className="flex flex-wrap items-center justify-between gap-3">
                <Tabs
                    label="Period"
                    current={isYear ? 'year' : 'month'}
                    tabs={[
                        { value: 'month', label: 'Month', href: at(month) },
                        { value: 'year', label: 'Year', href: at(year) },
                    ]}
                />
                <nav aria-label="Other periods" className="flex gap-2">
                    <LinkAsButton href={at(before)}>{isYear ? 'Year before' : 'Month before'}</LinkAsButton>
                    {after && <LinkAsButton href={at(after)}>{isYear ? 'Year after' : 'Month after'}</LinkAsButton>}
                </nav>
            </div>
            <section aria-label="Result" className="flex flex-wrap items-center gap-x-6 gap-y-3 rounded-xl bg-ink p-5 text-white">
                <Sum name="Income" paise={result.income} />
                <span aria-hidden="true" className="text-2xl">
                    −
                </span>
                <Sum name="Costs" paise={result.cost} />
                <span aria-hidden="true" className="text-2xl">
                    =
                </span>
                <Sum name={result.profit < 0 ? 'Estimated loss' : 'Estimated profit'} paise={Math.abs(result.profit)} large />
            </section>
            {unexplained.count > 0 && (
                <Message look="warn" title="Some payments are not counted yet" action={<LinkAsButton href={company.url('/bank')}>Go one by one</LinkAsButton>}>
                    {unexplained.count} bank {unexplained.count === 1 ? 'line waits' : 'lines wait'} for an answer: {rupees(unexplained.out)} out and {rupees(unexplained.in)} in.
                </Message>
            )}
            <div className="grid items-start gap-5 lg:grid-cols-2">
                <Rows title="Income" rows={result.incomeRows} none="No income in this period." at={at(period)} />
                <Rows title="Costs" rows={result.costRows} none="No costs in this period." at={at(period)} />
            </div>
            <Card title="How we count">
                <ul className="list-disc space-y-1 pl-5">
                    <li>An invoice counts on its date, also when it is not paid yet. GST is left out.</li>
                    <li>A cost counts on the day of the expense. GST that you can claim back is left out.</li>
                    <li>Computers, furniture and vehicles are spread over 3 years.</li>
                    <li>Loans, own transfers, your own money and tax payments do not count.</li>
                </ul>
            </Card>
            {why && (
                <SidePanel title={why.name} open onClose={() => router.get(at(period), {}, { preserveScroll: true })}>
                    <p className="text-2xl font-bold tabular-nums">{rupees(why.paise)}</p>
                    <p className="mb-2 text-muted">These entries make this number.</p>
                    <ul className="divide-y divide-line">
                        {why.entries.map((entry, place) => (
                            <li key={place}>
                                <Link href={company.url(entry.path)} className="flex min-h-14 items-center justify-between gap-3 rounded-lg py-2 hover:bg-soft">
                                    <span className="min-w-0">
                                        <span className="block font-semibold break-words">{entry.title}</span>
                                        <span className="block text-muted">
                                            {entry.day}
                                            {entry.note && `, ${entry.note}`}
                                        </span>
                                    </span>
                                    <span className="font-semibold tabular-nums">{rupees(entry.paise)}</span>
                                </Link>
                            </li>
                        ))}
                    </ul>
                    {why.more > 0 && <p className="pt-3 text-muted">And {why.more} more. Choose one month to see them.</p>}
                </SidePanel>
            )}
        </Page>
    );
}

function Sum({ name, paise, large = false }: { name: string; paise: number; large?: boolean }) {
    return (
        <p>
            <span className="block text-[#c6cad6]">{name}</span>
            <span className={`font-bold tabular-nums ${large ? 'text-3xl' : 'text-xl'}`}>{rupees(paise)}</span>
        </p>
    );
}

function Rows({ title, rows, none, at }: { title: string; rows: Row[]; none: string; at: string }) {
    return (
        <Card title={title}>
            {rows.length === 0 && <p className="text-muted">{none}</p>}
            <ul className="divide-y divide-line">
                {rows.map((row) => (
                    <li key={row.key} className="flex min-h-13 items-center justify-between gap-4">
                        <span className="min-w-0 break-words">{row.name}</span>
                        <span className="flex items-center gap-4">
                            <span className="font-semibold tabular-nums">{rupees(row.paise)}</span>
                            {row.key === 'private' ? (
                                <span className="w-11" />
                            ) : (
                                <Link href={`${at}&why=${row.key}`} preserveScroll className="inline-flex min-h-11 w-11 items-center font-semibold text-brand-dark underline underline-offset-4">
                                    Why?<span className="sr-only"> {row.name}</span>
                                </Link>
                            )}
                        </span>
                    </li>
                ))}
            </ul>
        </Card>
    );
}
