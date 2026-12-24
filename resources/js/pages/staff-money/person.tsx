import { Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { Page, useCompany } from '../../app/page';
import { AmountField, Button, Card, Choice, Empty, Facts, Field, Message, Row, SidePanel, Table, Tag } from '../../kit';
import { rupees } from '../../lib/money';

interface Props {
    person: { id: string; name: string; isYou: boolean };
    canPay: boolean;
    owedPaise: number;
    advanceLeftPaise: number;
    duePaise: number;
    today: string;
    open: { id: string; payee: string | null; category: string | null; spentOn: string | null; leftPaise: number }[];
    paybacks: { id: string; number: string; dated: string; paidPaise: number; fromAdvancePaise: number; how: string | null; reference: string | null; cancelled: boolean }[];
    advances: { id: string; dated: string; amountPaise: number; how: string | null; cancelled: boolean }[];
}

export default function PersonMoney(props: Props) {
    const { person, canPay, owedPaise, advanceLeftPaise, duePaise, open, paybacks, advances } = props;
    const company = useCompany();
    const [panel, setPanel] = useState<'pay' | 'give' | 'return' | null>(null);
    const holds = duePaise < 0;
    const settled = duePaise === 0 && owedPaise === 0;
    const who = person.isYou ? 'you' : person.name;

    return (
        <Page
            title={person.isYou ? 'My money' : person.name}
            note={person.isYou ? 'What the company owes you, and cash you hold for it.' : undefined}
            action={
                canPay &&
                !settled &&
                duePaise >= 0 && (
                    <Button look="main" onClick={() => setPanel('pay')}>
                        {duePaise > 0 ? `Pay back ${rupees(duePaise)}` : 'Settle with the advance'}
                    </Button>
                )
            }
        >
            <Card>
                <p className="text-muted">{holds ? `The company's money with ${who}` : `The company owes ${who}`}</p>
                <p className="mb-2 text-3xl font-bold tabular-nums">{rupees(Math.abs(duePaise))}</p>
                <Facts
                    list={[
                        ['Paid with own money', rupees(owedPaise)],
                        [advanceLeftPaise >= 0 ? 'Cash held from the company' : 'Spent more than the cash given', rupees(Math.abs(advanceLeftPaise))],
                    ]}
                />
                {canPay && (
                    <div className="mt-3 flex flex-wrap gap-2">
                        <Button onClick={() => setPanel('give')}>Give cash in advance</Button>
                        {advanceLeftPaise > 0 && <Button onClick={() => setPanel('return')}>Cash came back</Button>}
                    </div>
                )}
            </Card>

            <section className="space-y-3">
                <h2 className="text-lg font-bold">To pay back</h2>
                <Table
                    title="Expenses to pay back"
                    rows={open}
                    rowKey={(row) => row.id}
                    empty={<Empty title="Nothing is open">Approved expenses paid with own money show here.</Empty>}
                    columns={[
                        {
                            key: 'payee',
                            title: 'Paid to',
                            main: true,
                            show: (row) => (
                                <Link href={company.url(`/expenses/${row.id}`)} className="inline-flex min-h-11 items-center underline-offset-4 hover:underline">
                                    {row.payee}
                                </Link>
                            ),
                        },
                        { key: 'date', title: 'Date', show: (row) => row.spentOn },
                        { key: 'for', title: 'For', show: (row) => row.category },
                        { key: 'left', title: 'Amount', number: true, show: (row) => rupees(row.leftPaise) },
                    ]}
                />
            </section>

            {paybacks.length > 0 && (
                <Card title="Paid back">
                    <ul>
                        {paybacks.map((payback) => (
                            <Row
                                key={payback.id}
                                title={rupees(payback.paidPaise)}
                                note={[payback.dated, payback.how, payback.reference, payback.fromAdvancePaise > 0 ? `${rupees(payback.fromAdvancePaise)} from the advance` : null].filter(Boolean).join(', ')}
                                end={
                                    <span className="flex flex-wrap items-center justify-end gap-2">
                                        {payback.cancelled && <Tag look="bad">Cancelled</Tag>}
                                        <a
                                            href={company.url(`/staff-money/slips/${payback.id}`)}
                                            target="_blank"
                                            rel="noreferrer"
                                            className="inline-flex min-h-11 items-center font-semibold text-brand-dark underline underline-offset-4"
                                        >
                                            Slip {payback.number}
                                            <span className="sr-only"> in a new tab</span>
                                        </a>
                                        {canPay && !payback.cancelled && <CancelButton kind="payback" id={payback.id} name={`pay-back ${payback.number}`} />}
                                    </span>
                                }
                            />
                        ))}
                    </ul>
                </Card>
            )}

            {advances.length > 0 && (
                <Card title="Cash in advance">
                    <ul>
                        {advances.map((advance) => (
                            <Row
                                key={advance.id}
                                title={`${rupees(Math.abs(advance.amountPaise))} ${advance.amountPaise > 0 ? 'given' : 'came back'}`}
                                note={[advance.dated, advance.how].filter(Boolean).join(', ')}
                                end={advance.cancelled ? <Tag look="bad">Cancelled</Tag> : canPay ? <CancelButton kind="advance" id={advance.id} name={`advance of ${advance.dated}`} /> : undefined}
                            />
                        ))}
                    </ul>
                </Card>
            )}
            {panel && <MoneyPanel key={panel} kind={panel} {...props} onClose={() => setPanel(null)} />}
        </Page>
    );
}

function CancelButton({ kind, id, name }: { kind: string; id: string; name: string }) {
    const company = useCompany();
    return (
        <Button look="danger" onClick={() => router.post(company.url(`/staff-money/cancel/${kind}/${id}`), {}, { preserveScroll: true })}>
            Cancel<span className="sr-only"> {name}</span>
        </Button>
    );
}

const ways = [
    { value: 'upi', label: 'UPI' },
    { value: 'bank', label: 'Bank transfer' },
    { value: 'cash', label: 'Cash' },
];

function MoneyPanel({ kind, person, duePaise, advanceLeftPaise, today, onClose }: Props & { kind: 'pay' | 'give' | 'return'; onClose: () => void }) {
    const company = useCompany();
    const form = useForm<{ amount_paise: number | null; dated: string; paid_how: string | null; reference: string; returned: boolean }>({
        amount_paise: kind === 'pay' ? duePaise : kind === 'return' ? advanceLeftPaise : null,
        dated: today,
        paid_how: null,
        reference: '',
        returned: kind === 'return',
    });
    const title = { pay: `Pay back ${person.name}`, give: `Give ${person.name} cash in advance`, return: `Cash came back from ${person.name}` }[kind];
    const onlyAdvance = kind === 'pay' && duePaise === 0;

    return (
        <SidePanel
            title={title}
            open
            onClose={onClose}
            footer={
                <Button look="main" busy={form.processing} onClick={() => form.post(company.url(`/staff-money/${person.id}/${kind === 'pay' ? 'pay' : 'advance'}`), { preserveScroll: true, onSuccess: onClose })}>
                    Save
                </Button>
            }
        >
            <div className="space-y-5">
                {kind === 'pay' && <p>Pay from your bank or UPI app first. Then write it down here, and the slip is made.</p>}
                {kind === 'pay' && advanceLeftPaise > 0 && <Message title={`${rupees(advanceLeftPaise)} from the advance is used first`}>So you pay less now.</Message>}
                {!onlyAdvance && (
                    <>
                        <AmountField label="Amount" paise={form.data.amount_paise} onPaise={(paise) => form.setData('amount_paise', paise)} error={form.errors.amount_paise} />
                        <Choice label="How?" options={kind === 'pay' ? [...ways, { value: 'salary', label: 'With salary' }] : ways} value={form.data.paid_how} onChange={(value) => form.setData('paid_how', value)} error={form.errors.paid_how} />
                        <Field label="Payment reference" help="Helps to match it with the bank" value={form.data.reference} onChange={(event) => form.setData('reference', event.target.value)} error={form.errors.reference} />
                    </>
                )}
                <Field label="Date" type="date" value={form.data.dated} onChange={(event) => form.setData('dated', event.target.value)} error={form.errors.dated} />
            </div>
        </SidePanel>
    );
}
