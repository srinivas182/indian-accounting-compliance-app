import { Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { Page, useCompany } from '../../app/page';
import { Button, Card, Field, Icon, LinkAsButton, Message } from '../../kit';
import { MonthTabs } from './tabs';

interface Check {
    id: string;
    title: string;
    note: string;
    count: number;
    path: string;
}

interface Props {
    month: string;
    name: string;
    before: string;
    after: string | null;
    isRunning: boolean;
    checks: Check[];
    closed: { by: string; on: string; note: string | null; missing: string[] } | null;
}

export default function CloseMonth({ month, name, before, after, isRunning, checks, closed }: Props) {
    const company = useCompany();
    const mayClose = company.may('close_month') && !company.preview;
    const left = checks.filter((check) => check.count > 0);
    const next = left[0];

    return (
        <Page title={name} note={closed ? `Closed by ${closed.by} on ${closed.on}` : left.length === 0 ? 'Everything is there.' : `${checks.length - left.length} of ${checks.length} parts are complete`}>
            <MonthTabs current="close" />
            <nav aria-label="Months" className="flex flex-wrap gap-2">
                <LinkAsButton href={company.url(`/close?month=${before}`)}>Month before</LinkAsButton>
                {after && <LinkAsButton href={company.url(`/close?month=${after}`)}>Month after</LinkAsButton>}
            </nav>
            {closed && (
                <Message look="good" title={`${name} is closed`}>
                    Nobody can change it. {closed.note && `Note: ${closed.note}`}
                </Message>
            )}
            <Card title={closed ? 'What was checked' : 'What is left'}>
                <ul>
                    {checks.map((check) => {
                        const isDone = check.count === 0;
                        const words = (
                            <>
                                <span className={`grid size-9 shrink-0 place-items-center rounded-full ${isDone ? 'bg-good-soft text-good' : 'bg-warn-soft text-warn'}`}>
                                    <Icon name={isDone ? 'check' : 'alert'} />
                                </span>
                                <span className="min-w-0 grow">
                                    <span className="block font-semibold">
                                        {check.title}
                                        <span className="sr-only">{isDone ? ', done' : ', not done'}</span>
                                    </span>
                                    <span className={`block ${isDone ? 'text-muted' : ''}`}>{check.note}</span>
                                </span>
                            </>
                        );
                        return (
                            <li key={check.id} className="border-b border-line last:border-0">
                                {isDone ? (
                                    <div className="flex min-h-16 items-center gap-3 py-2">{words}</div>
                                ) : (
                                    <Link href={company.url(check.path)} className="flex min-h-16 items-center gap-3 rounded-lg py-2 hover:bg-soft">
                                        {words}
                                        <span className="shrink-0 font-semibold text-brand-dark underline underline-offset-4">{check === next ? 'Do this next' : 'Open'}</span>
                                    </Link>
                                )}
                            </li>
                        );
                    })}
                </ul>
            </Card>
            {!closed && company.may('pay_people') && !company.preview && <TellCa month={month} />}
            {!closed && mayClose && !isRunning && <CloseIt month={month} name={name} left={left.length} />}
            {!closed && isRunning && <p className="text-muted">You can close {name} when it is over.</p>}
            {company.may('download_pack') && (
                <Card title="The pack">
                    <p className="mb-3">One ZIP with an Excel index, statements, invoices, bills, vouchers and certificates.</p>
                    <LinkAsButton href={company.url(`/close/packs?month=${month}`)}>Get the pack</LinkAsButton>
                </Card>
            )}
            {closed && mayClose && <OpenAgain month={month} />}
        </Page>
    );
}

function TellCa({ month }: { month: string }) {
    const company = useCompany();
    const form = useForm<{ month: string; note?: string }>({ month });

    return (
        <Card title="Your part is done?">
            <p className="mb-3">Tell your CA that this month is ready. They see what is still missing.</p>
            <Button busy={form.processing} onClick={() => form.post(company.url('/close/ready'), { preserveScroll: true })}>
                Tell my CA
            </Button>
            <p role="alert" className="mt-2 font-semibold text-bad empty:hidden">
                {form.errors.note}
            </p>
        </Card>
    );
}

function CloseIt({ month, name, left }: { month: string; name: string; left: number }) {
    const company = useCompany();
    const form = useForm({ month, note: '' });

    return (
        <Card title={`Close ${name}`}>
            <form
                noValidate
                className="max-w-xl space-y-4"
                onSubmit={(event) => {
                    event.preventDefault();
                    form.post(company.url('/close'), { preserveScroll: true });
                }}
            >
                <p>After this nobody can change the month. It can be opened again, and everyone can see why.</p>
                {left > 0 && <Field label="Why is it closed with something missing?" value={form.data.note} onChange={(event) => form.setData('note', event.target.value)} error={form.errors.note} />}
                <Button type="submit" look="main" busy={form.processing}>
                    Close {name}
                </Button>
            </form>
        </Card>
    );
}

function OpenAgain({ month }: { month: string }) {
    const company = useCompany();
    const [open, setOpen] = useState(false);
    const form = useForm({ month, reason: '' });

    if (!open) return <Button onClick={() => setOpen(true)}>Open it again</Button>;

    return (
        <Card title="Open it again">
            <form
                noValidate
                className="max-w-xl space-y-4"
                onSubmit={(event) => {
                    event.preventDefault();
                    form.post(company.url('/close/open'), { preserveScroll: true, onSuccess: () => router.reload() });
                }}
            >
                <Field label="Why?" value={form.data.reason} onChange={(event) => form.setData('reason', event.target.value)} error={form.errors.reason} />
                <Button type="submit" look="main" busy={form.processing}>
                    Open it
                </Button>
            </form>
        </Card>
    );
}
