import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { Page, useCompany } from '../../app/page';
import { Button, Card, Facts, LinkAsButton, LinkRow, Message, Tag } from '../../kit';
import { rupees } from '../../lib/money';
import { CashWarning } from '../approvals/index';
import { Decide } from '../approvals/decide';
import { AddBills } from './add-bills';
import { BillPicture } from './bill-picture';
import { QuestionsHere, type EntryQuestions } from '../questions/here';
import { Comments } from './comments';
import { SplitBill } from './split-bill';
import { lineStatus, type Comment, type ExpenseFull } from './types';
import { WhyNoBill } from './why-no-bill';

interface Props {
    expense: ExpenseFull;
    canEdit: boolean;
    canDecide: boolean;
    comments: Comment[];
    questions: EntryQuestions;
    categories: { id: string; group: string; name: string }[];
    parts: { id: string; category: string | null; amountPaise: number }[];
}

export default function ShowExpense({ expense, canEdit, canDecide, comments, questions, categories, parts }: Props) {
    const company = useCompany();
    const status = lineStatus(expense);
    const url = company.url(`/expenses/${expense.id}`);
    const amount = rupees(expense.amountPaise ?? 0);

    return (
        <Page title={expense.payee} note={expense.category} action={canEdit && !expense.cancelled && <LinkAsButton href={`${url}/edit`}>Change</LinkAsButton>}>
            {expense.cancelled && (
                <Message look="warn" title="This expense is cancelled" action={canEdit && <Button onClick={() => router.post(`${url}/restore`)}>Bring it back</Button>}>
                    It is not counted anywhere.
                </Message>
            )}
            {expense.status === 'rejected' && (
                <Message look="bad" title="Not approved">
                    {expense.decisionNote}. You can change it and send it again.
                </Message>
            )}
            {canDecide && (
                <Card title={`${expense.addedBy} asks for ${amount}`}>
                    <Decide url={`${url}/decide`} amount={amount} />
                </Card>
            )}
            {expense.warnings.map((warning) => (
                <Message key={warning} look="bad" title="Check this before you pay">
                    {warning}
                </Message>
            ))}
            {expense.cashWarning && !expense.cancelled && <CashWarning />}
            <div className="grid items-start gap-5 lg:grid-cols-2">
                <div className="space-y-5">
                    <Card>
                        <div className="mb-2 flex flex-wrap items-center gap-3">
                            <p className="text-3xl font-bold tabular-nums">{amount}</p>
                            <Tag look={status.look}>{status.words}</Tag>
                        </div>
                        <Facts
                            list={[
                                ['Date', expense.spentOn],
                                ['Paid with', [expense.paidFrom, expense.paidHow].filter(Boolean).join(', ')],
                                ['Pay by', expense.dueOn],
                                ['Note', expense.purpose],
                                ['Bill number', expense.billNumber],
                                ['GST in the amount', expense.gstPaise === null ? null : rupees(expense.gstPaise)],
                                ['Payment reference', expense.reference],
                                ['No bill because', expense.hasBill ? null : expense.noBillReason],
                                ['Approved', expense.status === 'approved' ? expense.decidedOn : null],
                                ['Added by', `${expense.addedBy}, ${expense.addedOn}`],
                            ]}
                        />
                    </Card>
                    {parts.length > 0 && (
                        <Card title="Other parts of this bill">
                            <ul>
                                {parts.map((part) => (
                                    <LinkRow key={part.id} href={company.url(`/expenses/${part.id}`)} title={part.category ?? 'Not chosen'} end={<span className="font-semibold tabular-nums">{rupees(part.amountPaise)}</span>} />
                                ))}
                            </ul>
                        </Card>
                    )}
                    {canEdit && !company.preview && !expense.cancelled && <SplitBill url={`${url}/split`} totalPaise={expense.amountPaise ?? 0} categories={categories} />}
                    <QuestionsHere {...questions} />
                    <Card title="Notes">
                        <Comments comments={comments} url={company.preview ? undefined : `${url}/comments`} />
                    </Card>
                </div>
                <div className="space-y-5">
                    {expense.bill && <BillPicture url={`${url}/bill`} bill={expense.bill} />}
                    {expense.voucher && (
                        <Card title="Voucher">
                            <p className="mb-3">
                                Voucher {expense.voucher.number} is the proof for this payment. It was made on {new Date(`${expense.voucher.madeOn}T00:00:00`).toLocaleDateString('en-IN', { day: 'numeric', month: 'long', year: 'numeric' })}.
                                {!expense.bill && ' If a bill comes later, add it and the bill takes its place.'}
                            </p>
                            <div className="flex flex-wrap items-start gap-2">
                                <a
                                    href={company.url(`/vouchers/${expense.voucher.id}`)}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="inline-flex min-h-11 items-center rounded-xl border border-edge px-4 font-semibold hover:bg-soft"
                                >
                                    Open voucher<span className="sr-only"> in a new tab</span>
                                </a>
                                {canEdit && !expense.bill && <AddBills to={`/expenses/${expense.id}/bill`} label="Add the bill" look="plain" />}
                            </div>
                        </Card>
                    )}
                    {!expense.bill && !expense.voucher && canEdit && !expense.cancelled && <MissingBill id={expense.id} said={expense.noBillReason} />}
                </div>
            </div>
            {canEdit && !expense.cancelled && (
                <Button look="danger" onClick={() => router.post(`${url}/cancel`)}>
                    Cancel this expense
                </Button>
            )}
        </Page>
    );
}

function MissingBill({ id, said }: { id: string; said: string | null }) {
    const company = useCompany();
    const [none, setNone] = useState(false);
    const form = useForm({ no_bill_reason: '' });

    if (said) {
        return (
            <Message title="The voucher is made after approval" action={<AddBills to={`/expenses/${id}/bill`} label="Add a bill instead" look="plain" />}>
                You said: {said}.
            </Message>
        );
    }

    if (none) {
        return (
            <Card title="There is no bill">
                <form
                    noValidate
                    className="space-y-4"
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.post(company.url(`/expenses/${id}/no-bill`), { preserveScroll: true });
                    }}
                >
                    <WhyNoBill value={form.data.no_bill_reason} onChange={(value) => form.setData('no_bill_reason', value)} error={form.errors.no_bill_reason} />
                    <div className="flex flex-wrap gap-2">
                        <Button type="submit" look="main" busy={form.processing}>
                            Make a voucher
                        </Button>
                        <Button onClick={() => setNone(false)}>Back</Button>
                    </div>
                </form>
            </Card>
        );
    }

    return (
        <Message
            look="warn"
            title="The bill is missing"
            action={
                <div className="flex flex-wrap items-start gap-2">
                    <AddBills to={`/expenses/${id}/bill`} label="Add the bill" />
                    <Button onClick={() => setNone(true)}>There is no bill</Button>
                </div>
            }
        >
            A photo or PDF is enough. Your CA needs it as proof.
        </Message>
    );
}
