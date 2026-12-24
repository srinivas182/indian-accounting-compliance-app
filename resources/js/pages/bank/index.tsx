import { Link, router, useForm, usePoll } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { Page, useCompany } from '../../app/page';
import { Button, Card, Choice, Empty, Field, LinkAsButton, Message, Row, SidePanel, Table, Tabs, Tag, type Column } from '../../kit';
import { rupees } from '../../lib/money';
import { lineWords, type BankLineView } from './types';

interface Account {
    id: string;
    name: string;
    kind: 'bank' | 'card';
    last4: string | null;
    upTo: string | null;
    balancePaise: number | null;
    adds: boolean | null;
}

interface Props {
    accounts: Account[];
    account: string | null;
    adding: string[];
    cardMissing: number;
    show: 'todo' | 'all';
    openCount: number;
    month: string;
    monthName: string;
    before: string;
    after: string | null;
    lines: BankLineView[];
    statements: { id: string; account: string; from: string | null; to: string | null; lines: number; balances: boolean | null }[];
}

export default function Bank({ accounts, account, adding, cardMissing, show, openCount, monthName, before, after, lines, statements }: Props) {
    const company = useCompany();
    const mayMatch = company.may('match_bank') && !company.preview;
    const [isOpen, setIsOpen] = useState(false);
    const { start, stop } = usePoll(4000, {}, { autoStart: false });
    const isAdding = adding.length > 0;

    useEffect(() => {
        if (isAdding) start();
        else stop();
        return stop;
    }, [isAdding, start, stop]);

    const first = lines.find((line) => line.status === 'maybe') ?? lines[0];
    const at = (extra: Record<string, string>) => company.url(`/bank?${new URLSearchParams({ ...(account ? { account } : {}), ...extra })}`);

    if (accounts.length === 0) {
        return (
            <Page title="Bank and cards">
                <Empty
                    title="Start with your bank account"
                    action={
                        mayMatch && (
                            <Button look="main" onClick={() => setIsOpen(true)}>
                                Add an account
                            </Button>
                        )
                    }
                >
                    Then add its Excel or CSV statement. We sort the payments and tell you what is missing.
                </Empty>
                {isOpen && <AddAccount onClose={() => setIsOpen(false)} />}
            </Page>
        );
    }

    const columns: Column<BankLineView>[] = [
        {
            key: 'title',
            title: 'Who',
            main: true,
            show: (row) =>
                row.amountPaise === null ? (
                    row.title
                ) : (
                    <Link href={company.url(`/bank/lines/${row.id}`)} className="inline-flex min-h-11 items-center underline-offset-4 hover:underline">
                        {row.title}
                    </Link>
                ),
        },
        { key: 'dated', title: 'Date', show: (row) => row.dated },
        { key: 'what', title: 'What', show: (row) => row.what ?? 'Not known yet' },
        ...(accounts.length > 1 && !account ? [{ key: 'account', title: 'Account', show: (row: BankLineView) => row.account }] : []),
        { key: 'status', title: 'Status', show: (row) => <Tag look={lineWords[row.status].look}>{lineWords[row.status].words}</Tag> },
        { key: 'amount', title: 'Amount', number: true, show: (row) => (row.amountPaise === null ? 'Hidden' : `${row.amountPaise > 0 ? '+' : ''}${rupees(row.amountPaise)}`) },
    ];

    return (
        <Page
            title="Bank and cards"
            note={openCount === 0 ? 'Everything is sorted' : `${openCount} ${openCount === 1 ? 'line needs' : 'lines need'} you`}
            action={
                mayMatch &&
                show === 'todo' &&
                first && (
                    <LinkAsButton look="main" href={company.url(`/bank/lines/${first.id}`)}>
                        Go one by one
                    </LinkAsButton>
                )
            }
        >
            <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                {accounts.map((one) => (
                    <Card key={one.id} title={one.last4 ? `${one.name} ••${one.last4}` : one.name}>
                        {one.balancePaise !== null && <p className="text-2xl font-bold tabular-nums">{rupees(Math.abs(one.balancePaise))}</p>}
                        <p className="text-muted">{one.upTo ? `${one.kind === 'card' ? 'Owed' : 'Balance'} on ${one.upTo}` : 'No statement yet'}</p>
                        {one.adds === false && <Tag look="bad">Balance does not add up</Tag>}
                        {mayMatch && (
                            <div className="mt-3">
                                <UploadStatement accountId={one.id} name={one.name} isFirst={one.upTo === null} />
                            </div>
                        )}
                    </Card>
                ))}
                {mayMatch && (
                    <button type="button" onClick={() => setIsOpen(true)} className="min-h-24 rounded-xl border border-dashed border-edge p-5 text-left font-semibold hover:bg-soft">
                        Add another account or card
                    </button>
                )}
            </div>
            {adding.map((name) => (
                <Message key={name} title={`We are sorting the statement of ${name}`}>
                    This can take a few minutes. The lines show here by themselves.
                </Message>
            ))}
            {cardMissing > 0 && (
                <Message look="warn" title={`${rupees(cardMissing)} was paid to a credit card`}>
                    We do not know what was bought with it. Add the card as an account, then add its statement.
                </Message>
            )}
            <Tabs
                label="Lines"
                current={show}
                tabs={[
                    { value: 'todo', label: `Needs you (${openCount})`, href: at({ show: 'todo' }) },
                    { value: 'all', label: 'All lines', href: at({ show: 'all' }) },
                ]}
            />
            {show === 'all' && (
                <nav aria-label="Month" className="flex flex-wrap items-center gap-2">
                    <LinkAsButton href={at({ show: 'all', month: before })}>Month before</LinkAsButton>
                    <strong className="px-2">{monthName}</strong>
                    {after && <LinkAsButton href={at({ show: 'all', month: after })}>Month after</LinkAsButton>}
                </nav>
            )}
            <Table title="Bank lines" columns={columns} rows={lines} rowKey={(row) => row.id} empty={<Empty title="No lines here">Add a statement to an account above.</Empty>} />
            {statements.length > 0 && (
                <Card title="Files you added">
                    <ul>
                        {statements.map((statement) => (
                            <Row
                                key={statement.id}
                                title={statement.account}
                                note={`${statement.from} to ${statement.to}, ${statement.lines} new lines`}
                                end={
                                    <span className="flex flex-wrap items-center justify-end gap-2">
                                        <Tag look={statement.balances === false ? 'bad' : statement.balances ? 'good' : 'quiet'}>{statement.balances === false ? 'Does not add up' : statement.balances ? 'Adds up' : 'No balance in file'}</Tag>
                                        {mayMatch && <TakeBack id={statement.id} name={statement.account} />}
                                    </span>
                                }
                            />
                        ))}
                    </ul>
                </Card>
            )}
            {isOpen && <AddAccount onClose={() => setIsOpen(false)} />}
        </Page>
    );
}

function TakeBack({ id, name }: { id: string; name: string }) {
    const company = useCompany();
    const [error, setError] = useState<string | null>(null);
    return (
        <span>
            <Button onClick={() => router.delete(company.url(`/bank/statements/${id}`), { preserveScroll: true, onError: (errors) => setError(errors.statement ?? 'Try again.') })}>
                Take back<span className="sr-only"> the file of {name}</span>
            </Button>
            <span role="alert" className="block max-w-60 font-semibold text-bad empty:hidden">
                {error}
            </span>
        </span>
    );
}

function UploadStatement({ accountId, name, isFirst }: { accountId: string; name: string; isFirst: boolean }) {
    const company = useCompany();
    const form = useForm<{ account_id: string; file: File | null }>({ account_id: accountId, file: null });

    return (
        <div>
            <label className={`inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border px-4 font-semibold has-focus-visible:outline-3 has-focus-visible:outline-offset-2 has-focus-visible:outline-focus ${isFirst ? 'border-brand bg-brand text-white hover:bg-brand-dark' : 'border-edge hover:bg-soft'}`}>
                <input
                    type="file"
                    accept=".csv,.xls,.xlsx,.txt"
                    className="sr-only"
                    disabled={form.processing}
                    onChange={(event) => {
                        const file = event.target.files?.[0] ?? null;
                        event.target.value = '';
                        if (!file) return;
                        form.transform((data) => ({ ...data, file }));
                        form.post(company.url('/bank/statements'), { forceFormData: true });
                    }}
                />
                {form.processing ? 'Reading' : 'Add statement'}
                <span className="sr-only"> of {name}</span>
            </label>
            <p role="alert" className="mt-1 font-semibold text-bad empty:hidden">
                {form.errors.file ?? form.errors.account_id}
            </p>
        </div>
    );
}

function AddAccount({ onClose }: { onClose: () => void }) {
    const company = useCompany();
    const form = useForm<{ kind: 'bank' | 'card'; name: string; last4: string }>({ kind: 'bank', name: '', last4: '' });

    return (
        <SidePanel
            title="Add an account"
            open
            onClose={onClose}
            footer={
                <Button look="main" busy={form.processing} onClick={() => form.post(company.url('/bank/accounts'), { onSuccess: onClose })}>
                    Add
                </Button>
            }
        >
            <div className="space-y-5">
                <Choice
                    label="What is it?"
                    options={[
                        { value: 'bank', label: 'Bank account' },
                        { value: 'card', label: 'Credit card' },
                    ]}
                    value={form.data.kind}
                    onChange={(kind) => form.setData('kind', kind)}
                />
                <Field label="Name" help="Such as HDFC current account" value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} error={form.errors.name} />
                <Field label="Last 4 digits, if you like" inputMode="numeric" maxLength={4} help="We never ask for the full number." value={form.data.last4} onChange={(event) => form.setData('last4', event.target.value.replace(/\D/g, '').slice(0, 4))} error={form.errors.last4} />
                {form.data.kind === 'bank' && <Message title="We cannot touch your money">You download the statement from your bank and add the file here. We never ask for your bank password.</Message>}
            </div>
        </SidePanel>
    );
}
