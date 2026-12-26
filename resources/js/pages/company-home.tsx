import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { InstallCard } from '../app/install';
import { Page, useCompany } from '../app/page';
import { Card, Icon, LinkAsButton, LinkRow, MoneyBars, Tag, type IconName } from '../kit';
import { rupees, shortRupees } from '../lib/money';
import { Risks, type Risk } from './dashboard/risks';
import { ScoreRing } from './review/score-ring';
import { AddBills } from './expenses/add-bills';

interface Step {
    title: string;
    note: string;
    done: boolean;
    path: string | null;
}

interface Owed {
    paise: number;
    count: number;
    latePaise: number;
}

interface Props {
    setup: Step[] | null;
    risks: Risk[];
    profit: {
        year: number;
        yearPeriod: string;
        month: number;
        sameDaysBefore: number;
        monthPeriod: string;
        monthName: string;
        costs: { key: string; name: string; paise: number }[];
        costTotal: number;
        months: { month: string; name: string; income: number; cost: number }[];
        cash: { bankPaise: number | null; cardPaise: number; upTo: string | null };
        unexplained: { out: number; in: number; count: number };
    } | null;
    iq: { score: number | null; words: string } | null;
    toGet: Owed | null;
    toPay: Owed | null;
    mine: { duePaise: number; waiting: number; drafts: number } | null;
}

const whole = (paise: number) => rupees(Math.round(paise / 100) * 100);
const day = (iso: string) => new Date(`${iso}T00:00:00`).toLocaleDateString('en-IN', { day: 'numeric', month: 'short' });

export default function CompanyHome({ setup, risks, profit, iq, toGet, toPay, mine }: Props) {
    const company = useCompany();
    const mayAdd = company.may('add_expenses');
    const isNew = profit === null && (setup !== null || risks.length === 0);

    return (
        <Page
            title={`${isNew ? 'Welcome' : 'Hello'}, ${company.person.split(' ')[0]}`}
            note={profit ? 'This is how your business is doing.' : setup ? 'Your company is ready. Do one thing next.' : company.name}
            action={
                mayAdd &&
                !isNew && (
                    <div className="flex flex-wrap items-center gap-2">
                        <LinkAsButton href={company.url('/expenses/new')}>No bill? Type it</LinkAsButton>
                        <AddBills look="main" />
                    </div>
                )
            }
        >
            {mayAdd && isNew && (
                <section className="torn rounded-t-2xl bg-night p-5 text-white sm:p-6">
                    <h2 className="text-xl font-bold">Add a bill</h2>
                    <p className="mb-4">Take a photo or choose a PDF. We read it for you.</p>
                    <div className="flex flex-wrap gap-2">
                        <AddBills look="plain" />
                        <Link href={company.url('/expenses/new')} className="inline-flex min-h-11 items-center px-2 font-semibold underline underline-offset-4">
                            No bill? Type it
                        </Link>
                    </div>
                </section>
            )}

            <InstallCard />

            {profit && (
                <section aria-label="Your numbers" className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <div className="torn rounded-t-2xl bg-night p-5 text-white sm:col-span-2 sm:p-6">
                        <p>{profit.year < 0 ? 'Estimated loss this year' : 'Estimated profit this year'}</p>
                        <p className="text-5xl font-bold tabular-nums">{whole(Math.abs(profit.year))}</p>
                        <p className="mt-1 flex flex-wrap items-center justify-between gap-x-4">
                            <span>
                                {profit.monthName} so far: {whole(profit.month)}
                                <span className="block text-[#d3cff7]">Same days last month: {whole(profit.sameDaysBefore)}</span>
                                {profit.unexplained.count > 0 && <span className="block text-[#ffcf70]">{profit.unexplained.count === 1 ? '1 payment is' : `${profit.unexplained.count} payments are`} not counted yet</span>}
                            </span>
                            <Link href={company.url(`/profit?period=${profit.yearPeriod}`)} className="inline-flex min-h-11 items-center font-semibold underline underline-offset-4">
                                Why?<span className="sr-only"> See how the profit was made</span>
                            </Link>
                        </p>
                    </div>
                    <Number
                        icon="bank"
                        name="In the bank"
                        value={profit.cash.bankPaise === null ? 'Not known yet' : shortRupees(profit.cash.bankPaise)}
                        note={profit.cash.bankPaise === null ? 'Add a bank statement' : `On ${day(profit.cash.upTo ?? '')}${profit.cash.cardPaise > 0 ? `. Cards: ${shortRupees(profit.cash.cardPaise)} to pay` : ''}`}
                        href={company.url('/bank')}
                    />
                    {toGet && <Number icon="in" name="Customers owe you" value={shortRupees(toGet.paise)} note={toGet.latePaise > 0 ? <strong className="text-bad">{shortRupees(toGet.latePaise)} is late</strong> : 'Nothing is late'} href={company.url('/invoices')} />}
                </section>
            )}
            {!profit && !mine && (toGet || toPay) && (
                <section aria-label="Your numbers" className="grid gap-3 sm:grid-cols-2">
                    {toGet && <Number icon="in" name="Customers owe" value={shortRupees(toGet.paise)} note={toGet.latePaise > 0 ? <strong className="text-bad">{shortRupees(toGet.latePaise)} is late</strong> : 'Nothing is late'} href={company.url('/invoices')} />}
                    {toPay && <Number icon="clock" name="Bills to pay" value={shortRupees(toPay.paise)} note={toPay.latePaise > 0 ? <strong className="text-bad">{shortRupees(toPay.latePaise)} is late</strong> : `${toPay.count} waiting`} href={company.url('/to-pay')} />}
                </section>
            )}

            {iq && iq.score !== null && (
                <Link href={company.url('/profit/review')} className="flex flex-wrap items-center gap-4 rounded-2xl bg-white p-4 hover:bg-soft">
                    <ScoreRing score={iq.score} size={72} />
                    <span className="min-w-0 grow basis-40">
                        <span className="block text-lg font-bold">Financial IQ: {iq.words}</span>
                        <span className="block text-muted">Cash, customers, spending, papers and taxes last month</span>
                    </span>
                    <span className="font-semibold text-brand-dark underline underline-offset-4">See the review</span>
                </Link>
            )}

            {!mine && (profit !== null || risks.length > 0) && <Risks risks={risks} />}

            {profit && (
                <div className="grid items-start gap-5 lg:grid-cols-[3fr_2fr]">
                    <Card title="Last 6 months">
                        <MoneyBars months={profit.months} />
                    </Card>
                    <Card title={`Where money went in ${profit.monthName}`}>
                        {profit.costs.length === 0 ? (
                            <p className="text-muted">No costs yet this month.</p>
                        ) : (
                            <ul className="space-y-3">
                                {profit.costs.map((cost) => (
                                    <li key={cost.key}>
                                        <Link href={company.url(cost.key === 'private' ? `/profit?period=${profit.monthPeriod}` : `/profit?period=${profit.monthPeriod}&why=${cost.key}`)} className="block min-h-11 rounded-lg hover:bg-soft">
                                            <span className="flex justify-between gap-4">
                                                <span className="font-semibold">{cost.name}</span>
                                                <span className="tabular-nums">{whole(cost.paise)}</span>
                                            </span>
                                            <span aria-hidden="true" className="mt-1 block h-2 rounded-full bg-line">
                                                <span className="block h-2 rounded-full bg-[#d97706]" style={{ width: `${Math.max(2, Math.min(100, (cost.paise / Math.max(1, profit.costTotal)) * 100))}%` }} />
                                            </span>
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Card>
                </div>
            )}

            {mine && (
                <Card title="My money">
                    <ul>
                        <LinkRow
                            href={company.url('/staff-money')}
                            title={mine.duePaise > 0 ? `The company owes you ${rupees(mine.duePaise)}` : mine.duePaise < 0 ? `You hold ${rupees(-mine.duePaise)} of the company` : 'All is settled'}
                            note={mine.waiting > 0 ? `${mine.waiting} waiting for approval` : 'Nothing waits for approval'}
                        />
                        {mine.drafts > 0 && <LinkRow href={company.url('/bills')} title={mine.drafts === 1 ? 'One bill is not finished' : `${mine.drafts} bills are not finished`} note="Answer what is missing" end={<Tag look="warn">Do now</Tag>} />}
                    </ul>
                </Card>
            )}

            {setup && (
                <Card title="Set up" action={<p className="font-semibold">{`${setup.filter((step) => step.done).length} of ${setup.length} done`}</p>}>
                    <ul>
                        {setup.map((step) => (
                            <LinkRow key={step.title} href={company.url(step.path ?? '')} title={step.title} note={step.note} end={<Tag look={step.done ? 'good' : 'info'}>{step.done ? 'Done' : 'Next'}</Tag>} />
                        ))}
                    </ul>
                </Card>
            )}
        </Page>
    );
}

function Number({ icon, name, value, note, href }: { icon: IconName; name: string; value: string; note: ReactNode; href: string }) {
    return (
        <Link href={href} className="block rounded-2xl bg-white p-5 hover:bg-soft">
            <span className="mb-3 grid size-10 place-items-center rounded-xl bg-marigold-soft">
                <Icon name={icon} />
            </span>
            <span className="block text-muted">{name}</span>
            <span className="block text-3xl font-bold tabular-nums">{value}</span>
            <span className="block">{note}</span>
        </Link>
    );
}
